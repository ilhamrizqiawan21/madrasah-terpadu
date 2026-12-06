<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Migration\MigrationReset;
use App\Support\InitialPassword;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Throwable;

/**
 * Migrasi data dari aplikasi lama (amaljayaberkah.id) ke produksi (ADR-064).
 * Sumber: folder potret JSON hasil `GET <halaman>?ajax=1` (berisi data pribadi: simpan DI LUAR repo, hapus setelah selesai).
 * Keuangan TIDAK dimigrasi; hanya tagihan SPP, seluruhnya berstatus belum lunas tanpa pembayaran.
 *
 *   php artisan legacy:migrate ~/legacy-import/segar-20261206 --reset --dry-run
 *   php artisan legacy:migrate ~/legacy-import/segar-20261206 --reset
 *
 * Seluruh proses (reset + impor) satu transaksi: gagal di mana pun = tidak ada yang berubah.
 */
final class LegacyMigrate extends Command
{
    protected $signature = 'legacy:migrate {dir : Folder potret JSON}
        {--reset : Kosongkan data contoh dulu (MigrationReset) dalam transaksi yang sama}
        {--dry-run : Jalankan semuanya lalu batalkan}';

    protected $description = 'Reset data contoh + impor data non-keuangan dari aplikasi lama (ADR-064)';

    private const MONTHS = [
        'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6,
        'juli' => 7, 'agustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
    ];

    /** @var array<string, int|string> */
    private array $count = [];

    /** @var list<string> */
    private array $notes = [];

    /** @var array<string, int> */
    private array $units = [];

    /** @var array<string, int> */
    private array $roles = [];

    private string $dir = '';

    private string $hashStudent = '';

    private string $hashGuardian = '';

    private string $hashStaff = '';

    private int $actorId = 0;

    /** @var array<int, int> legacy student id => new student id */
    private array $studentMap = [];

    public function handle(): int
    {
        $this->dir = rtrim((string) $this->argument('dir'), '/');
        if (! is_dir($this->dir)) {
            $this->error("Folder tidak ditemukan: {$this->dir}");

            return self::FAILURE;
        }

        DB::beginTransaction();

        try {
            if ($this->option('reset')) {
                $report = (new MigrationReset)->run();
                $this->line('— RESET —');
                foreach ($report as $table => $r) {
                    if ($r['before'] !== $r['after']) {
                        $this->line(sprintf('  %-34s %6d → %d', $table, $r['before'], $r['after']));
                    }
                }
            }

            $this->units = DB::table('units')->pluck('id', 'code')->map(fn ($v): int => (int) $v)->all();
            foreach (['MI', 'RA', 'TPQ'] as $code) {
                if (! isset($this->units[$code])) {
                    throw new RuntimeException("Unit {$code} belum ada.");
                }
            }
            $this->roles = DB::table('roles')->pluck('id', 'name')->map(fn ($v): int => (int) $v)->all();
            $this->actorId = (int) DB::table('users')->where('username', 'dikolaka')->value('id');
            $this->hashStudent = Hash::make(InitialPassword::STUDENT_DEFAULT);
            $this->hashGuardian = Hash::make(InitialPassword::GUARDIAN_DEFAULT);
            $this->hashStaff = Hash::make(InitialPassword::STAFF_DEFAULT);

            $this->line('— IMPOR —');
            $this->masters();
            $this->staff();
            $this->students();
            $this->guardians();
            $this->sppInvoices();
            $this->audit();

            $orphans = (new MigrationReset)->orphans();
            if ($orphans !== []) {
                throw new RuntimeException("Referensi yatim setelah impor:\n".implode("\n", $orphans));
            }
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage());
            $this->line($e->getFile().':'.$e->getLine());

            return self::FAILURE;
        }

        foreach ($this->count as $k => $v) {
            $this->line(sprintf('  %-40s %s', $k, $v));
        }
        foreach ($this->notes as $n) {
            $this->warn('  ! '.$n);
        }

        if ($this->option('dry-run')) {
            DB::rollBack();
            $this->warn('DRY RUN: semua perubahan dibatalkan.');
        } else {
            DB::commit();
            $this->info('Selesai, tersimpan.');
        }

        return self::SUCCESS;
    }

    private function bump(string $key, int $by = 1): void
    {
        $this->count[$key] = (int) ($this->count[$key] ?? 0) + $by;
    }

    /** @return list<array<string, mixed>> */
    private function load(string $name): array
    {
        $path = "{$this->dir}/{$name}.json";
        if (! is_file($path)) {
            throw new RuntimeException("Berkas potret tidak ada: {$name}.json");
        }

        $d = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        if (! array_is_list($d)) {
            throw new RuntimeException("{$name}.json bukan daftar.");
        }

        return $d;
    }

    private function unitOf(string $text): int
    {
        $t = strtoupper(trim($text));
        foreach (['TPQ', 'RA', 'MI'] as $code) {
            if (str_starts_with($t, $code)) {
                return $this->units[$code];
            }
        }

        throw new RuntimeException("Unit tidak dikenali: {$text}");
    }

    private function clean(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $s = trim((string) $v);

        return ($s === '' || $s === '-') ? null : $s;
    }

    private function date(mixed $v): ?string
    {
        $s = $this->clean($v);
        if ($s === null) {
            return null;
        }
        try {
            return CarbonImmutable::parse($s)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function stamp(mixed $v): string
    {
        $s = $this->clean($v);
        try {
            return $s === null ? now()->toDateTimeString() : CarbonImmutable::parse($s)->toDateTimeString();
        } catch (Throwable) {
            return now()->toDateTimeString();
        }
    }

    private function assignRole(int $userId, string $role): void
    {
        DB::table('model_has_roles')->insertOrIgnore([
            'role_id' => $this->roles[$role], 'model_type' => 'App\\Models\\User', 'model_id' => $userId,
        ]);
    }

    private function masters(): void
    {
        $code = $this->call('legacy:import');
        if ($code !== self::SUCCESS) {
            throw new RuntimeException('legacy:import (struktur sekolah) gagal.');
        }
    }

    private function staff(): void
    {
        foreach ($this->load('pengguna__karyawan') as $r) {
            $username = (string) $this->clean($r['username']);
            if ($username === '') {
                $this->bump('pegawai dilewati (tanpa username)');

                continue;
            }
            if (DB::table('users')->where('username', $username)->exists()) {
                $this->bump('pegawai dilewati (username sudah ada/dipertahankan)');

                continue;
            }

            $type = (string) $r['employee_type'];
            $status = (string) $r['employment_status'];
            $isTeacher = stripos($type, 'Guru') !== false;
            $isUnitAdmin = stripos($type, 'Admin Unit') !== false;
            $assignment = $isUnitAdmin ? 'admin_unit' : ($isTeacher ? 'guru' : 'staff');
            $emp = match (true) {
                stripos($status, 'GTY') !== false => 'gty',
                stripos($status, 'PTY') !== false => 'pty',
                stripos($status, 'Tetap') !== false => $isTeacher ? 'gty' : 'pty',
                default => $isTeacher ? 'gtt' : 'ptt',
            };

            $phone = $this->clean($r['phone']);
            $email = $this->clean($r['email']);
            if ($phone !== null && DB::table('users')->where('phone', $phone)->exists()) {
                $phone = null;
            }
            if ($email !== null && DB::table('users')->where('email', $email)->exists()) {
                $email = null;
            }

            $userId = DB::table('users')->insertGetId([
                'name' => (string) $r['full_name'], 'username' => $username, 'phone' => $phone, 'email' => $email,
                'password' => $this->hashStaff, 'is_active' => true,
                'created_at' => $this->stamp($r['created_at']), 'updated_at' => now(),
            ]);
            if ($isTeacher) {
                $this->assignRole($userId, 'guru');
            }

            DB::table('staff_profiles')->insert([
                'user_id' => $userId, 'unit_id' => $this->unitOf((string) $r['unit_name']),
                'title_prefix' => $this->clean($r['title_prefix']), 'title_suffix' => $this->clean($r['title_suffix']),
                'nip' => $this->clean($r['nip']), 'nik' => $this->clean($r['nik']), 'nuptk' => $this->clean($r['nuptk']),
                'gender' => in_array($r['gender'], ['L', 'P'], true) ? $r['gender'] : null,
                'birth_place' => $this->clean($r['place_of_birth']), 'birth_date' => $this->date($r['date_of_birth']),
                'address' => $this->clean($r['address']),
                'position' => $this->clean($r['role_name']),
                'assignment_type' => $assignment, 'employment_status' => $emp,
                'base_salary' => (int) round((float) ($r['base_salary'] ?? 0)),
                'allowance' => (int) round((float) ($r['allowance'] ?? 0)),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->bump('pegawai');
            if (! $isTeacher) {
                $this->bump('pegawai non-guru tanpa peran (admin menetapkan sendiri)');
            }
        }
    }

    private function students(): void
    {
        $yearId = (int) DB::table('academic_years')->where('is_active', true)->value('id');
        if ($yearId === 0) {
            throw new RuntimeException('Tahun ajaran aktif tidak ada.');
        }

        $classrooms = [];
        foreach (DB::table('classrooms')->where('academic_year_id', $yearId)->get(['id', 'unit_id', 'name']) as $c) {
            $classrooms[$c->unit_id.'|'.$c->name] = (int) $c->id;
        }

        $rows = [];
        foreach ($this->load('pengguna__siswa-aktif') as $r) {
            $rows[] = [$r, 'active'];
        }
        foreach ($this->load('pengguna__arsip-mutasi') as $r) {
            $rows[] = [$r, (string) $r['status'] === 'Drop Out' ? 'dropout' : 'moved'];
        }

        $seenNis = [];
        foreach ($rows as [$r, $kind]) {
            $nis = (string) $this->clean($r['nis']);
            if ($nis === '' || isset($seenNis[$nis]) || DB::table('students')->where('nis', $nis)->exists()) {
                $this->bump('siswa dilewati (NIS kosong/ganda)');

                continue;
            }
            $seenNis[$nis] = true;
            $unitId = $this->unitOf((string) $r['unit_name']);
            $name = (string) $r['full_name'];

            $userId = null;
            if ($kind === 'active') {
                $username = 'siswa.'.mb_strtolower($nis);
                if (DB::table('users')->where('username', $username)->exists()) {
                    $this->bump('akun siswa dilewati (username ganda)');
                } else {
                    $userId = DB::table('users')->insertGetId([
                        'name' => $name, 'username' => $username, 'password' => $this->hashStudent, 'is_active' => true,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $this->assignRole($userId, 'siswa');
                }
            }

            $studentId = DB::table('students')->insertGetId([
                'unit_id' => $unitId, 'user_id' => $userId, 'nis' => $nis, 'nisn' => $this->clean($r['nisn']),
                'family_card_number' => $this->clean($r['family_card_no']),
                'name' => $name, 'gender' => $r['gender'] === 'P' ? 'P' : 'L',
                'birth_place' => $this->clean($r['place_of_birth']), 'birth_date' => $this->date($r['date_of_birth']),
                'religion' => $this->clean($r['religion']), 'address' => $this->clean($r['address']),
                'father_name' => $this->clean($r['father_name']), 'father_occupation' => $this->clean($r['father_occupation']),
                'mother_name' => $this->clean($r['mother_name']), 'mother_occupation' => $this->clean($r['mother_occupation']),
                'photo_path' => null,
                'status' => match ($kind) {
                    'active' => 'active', 'dropout' => 'inactive', default => 'moved'
                },
                'created_at' => $this->stamp($r['created_at']), 'updated_at' => now(),
            ]);
            $this->studentMap[(int) $r['id']] = $studentId;
            $this->bump($kind === 'active' ? 'siswa aktif' : "siswa arsip ($kind)");

            if ($kind !== 'active') {
                DB::table('student_mutations')->insert([
                    'student_id' => $studentId, 'type' => $kind === 'dropout' ? 'dropout' : 'out',
                    'mutated_on' => $this->date($r['updated_at']) ?? now()->toDateString(),
                    'reason' => 'Dimigrasikan dari aplikasi lama ('.($kind === 'dropout' ? 'Drop Out' : 'Mutasi').')',
                    'recorded_by' => $this->actorId, 'created_at' => now(),
                ]);

                continue;
            }

            $level = trim((string) preg_replace('/^Kelas\s+/i', '', (string) $r['level_name']));
            $group = trim((string) $r['rombel_name']);
            $classroomName = str_starts_with((string) $r['unit_name'], 'MI') ? "{$level}-{$group}" : $group;
            $classroomId = $classrooms[$unitId.'|'.$classroomName] ?? null;
            if ($classroomId === null) {
                $this->bump('siswa tanpa rombel (rombel tidak ditemukan)');

                continue;
            }
            DB::table('enrollments')->insert([
                'student_id' => $studentId, 'classroom_id' => $classroomId, 'academic_year_id' => $yearId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->bump('penempatan rombel');
        }
    }

    private function guardians(): void
    {
        $students = [];
        foreach ([...$this->load('pengguna__siswa-aktif'), ...$this->load('pengguna__arsip-mutasi')] as $s) {
            $students[(int) $s['id']] = $s;
        }

        /** @var array<string, list<array<string, mixed>>> $byPhone */
        $byPhone = [];
        foreach ($this->load('pengguna__orang-tua') as $o) {
            $phone = preg_replace('/\D/', '', (string) $o['phone']);
            if ($phone === '' || $phone === null) {
                $this->bump('wali dilewati (tanpa nomor HP)');

                continue;
            }
            $byPhone[$phone][] = $o;
        }

        $primarySet = [];
        foreach ($byPhone as $phone => $group) {
            $first = $group[0];
            $existing = DB::table('users')->where('phone', $phone)->orWhere('username', $phone)->first();

            if ($existing !== null && DB::table('guardians')->where('user_id', $existing->id)->exists()) {
                $userId = (int) $existing->id;
            } elseif ($existing !== null) {
                $userId = (int) $existing->id;
                $this->assignRole($userId, 'wali');
                $this->bump('wali memakai akun yang sudah ada (nomor sama)');
            } else {
                $userId = DB::table('users')->insertGetId([
                    'name' => (string) $first['full_name'], 'username' => $phone, 'phone' => $phone,
                    'email' => null, 'password' => $this->hashGuardian, 'is_active' => true,
                    'created_at' => $this->stamp($first['created_at']), 'updated_at' => now(),
                ]);
                $this->assignRole($userId, 'wali');
                $this->bump('akun wali');
            }

            $guardianId = DB::table('guardians')->where('user_id', $userId)->value('id');
            $childIds = collect($group)->flatMap(fn (array $o): array => array_map('intval', (array) $o['connected_student_ids']))->unique()->values();
            $relations = $childIds->map(fn (int $id): ?string => $students[$id]['family_relationship'] ?? null)->filter();
            $relation = $relations->contains(fn ($r): bool => str_starts_with((string) $r, 'Ibu')) && ! $relations->contains(fn ($r): bool => str_starts_with((string) $r, 'Ayah')) ? 'ibu' : 'ayah';

            if ($guardianId === null) {
                $guardianId = DB::table('guardians')->insertGetId([
                    'user_id' => $userId, 'name' => (string) $first['full_name'], 'phone' => $phone,
                    'relation' => $relation, 'family_card_number' => $this->clean($first['family_card_no'] ?? null),
                    'address' => $this->clean($first['address']),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->bump('wali');
            }

            foreach ($childIds as $legacyId) {
                $newId = $this->studentMap[$legacyId] ?? null;
                if ($newId === null) {
                    $this->bump('tautan wali→siswa dilewati (siswa tidak dimigrasi)');

                    continue;
                }
                $rel = str_starts_with((string) ($students[$legacyId]['family_relationship'] ?? ''), 'Ibu') ? 'ibu' : 'ayah';
                $isPrimary = ! isset($primarySet[$newId]);
                $primarySet[$newId] = true;
                DB::table('guardian_student')->insertOrIgnore([
                    'guardian_id' => $guardianId, 'student_id' => $newId, 'relation' => $rel, 'is_primary' => $isPrimary,
                ]);
                $this->bump('tautan wali→siswa');
            }
        }

        $without = count(array_diff(array_values($this->studentMap), array_keys($primarySet)));
        $this->bump('siswa tanpa wali', $without);
    }

    private function sppInvoices(): void
    {
        $feeTypes = [];
        foreach (['MI', 'RA', 'TPQ'] as $code) {
            $id = DB::table('fee_types')->where('unit_id', $this->units[$code])->where('name', "SPP {$code}")->value('id');
            if ($id === null) {
                throw new RuntimeException("Jenis biaya 'SPP {$code}' tidak ada.");
            }
            $feeTypes[$code] = (int) $id;
        }

        $horizon = CarbonImmutable::now('Asia/Makassar')->addDays(7)->toDateString();
        /** @var list<array<string, mixed>> $batch */
        $batch = [];
        $sum = 0;
        $skippedStudents = [];

        foreach ($this->load('keuangan-siswa__tagihan-cicilan') as $i) {
            if (! str_starts_with((string) $i['title'], 'SPP')) {
                $this->bump('tagihan non-SPP tidak diimpor (uang pangkal/formulir/lainnya)');

                continue;
            }
            $studentId = $this->studentMap[(int) $i['student_id']] ?? null;
            if ($studentId === null) {
                $skippedStudents[(int) $i['student_id']] = true;
                $this->bump('tagihan SPP dilewati (siswa tidak dimigrasi)');

                continue;
            }
            if (! preg_match('/^(\p{L}+)\s+(\d{4})$/u', trim((string) $i['billing_period']), $m) || ! isset(self::MONTHS[mb_strtolower($m[1])])) {
                throw new RuntimeException('Periode tagihan tidak dikenali: '.$i['billing_period']);
            }
            $period = sprintf('%04d-%02d-01', (int) $m[2], self::MONTHS[mb_strtolower($m[1])]);
            $unitCode = match (true) {
                str_starts_with((string) $i['title'], 'SPP TPQ') => 'TPQ',
                str_starts_with((string) $i['title'], 'SPP RA') => 'RA',
                default => 'MI',
            };
            $amount = (int) round((float) $i['total_amount']);
            $dueDate = $this->date($i['due_date']) ?? $period;

            $batch[] = [
                'student_id' => $studentId, 'fee_type_id' => $feeTypes[$unitCode], 'billing_run_id' => null,
                'period' => $period, 'description' => (string) $i['title'], 'amount' => $amount,
                'adjustment_total' => 0, 'paid_total' => 0, 'due_date' => $dueDate, 'status' => 'unpaid',
                'created_at' => $this->stamp($i['created_at']), 'updated_at' => now(),
            ];
            $sum += $amount;
            $this->bump('tagihan SPP (belum lunas)');
        }
        foreach (array_chunk($batch, 500) as $chunk) {
            DB::table('invoices')->insert($chunk);
        }

        $this->count['total nominal SPP (Rp)'] = $sum;
        if ($skippedStudents !== []) {
            $this->notes[] = count($skippedStudents).' siswa pada tagihan SPP tidak ada di daftar aktif/arsip aplikasi lama (dilewati).';
        }

        // Tagihan yang jatuh tempo dalam 7 hari ke depan atau sudah lewat: tandai pengingat sudah "terkirim"
        // agar wali baru tidak langsung dibanjiri WhatsApp dari akun yang baru dibuat (SendInvoiceDueReminders).
        $ids = DB::table('invoices')->where('due_date', '<=', $horizon)->pluck('id');
        foreach ($ids->chunk(500) as $chunk) {
            $rows = [];
            foreach ($chunk as $id) {
                foreach (['before_due', 'overdue'] as $kind) {
                    $rows[] = ['invoice_id' => $id, 'kind' => $kind, 'sent_at' => now()];
                }
            }
            DB::table('invoice_reminders')->insertOrIgnore($rows);
        }
        $this->bump('pengingat tagihan ditahan', $ids->count());
    }

    private function audit(): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $this->actorId, 'action' => 'legacy_migration',
            'subject_type' => 'system', 'subject_id' => 0,
            'before' => null, 'after' => json_encode($this->count, JSON_UNESCAPED_UNICODE),
            'ip' => null, 'user_agent' => 'artisan legacy:migrate', 'created_at' => now(),
        ]);
    }
}
