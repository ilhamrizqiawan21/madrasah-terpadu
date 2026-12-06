<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Migrasi data kecil non-keuangan dari potret aplikasi lama (ADR-064, lanjutan `legacy:migrate-academic`):
 * aset, buku, armada, tiket helpdesk, izin pegawai dan siswa, modul ajar, undangan rapat, produk koperasi.
 * Sekali-jalan: satu transaksi; --dry-run membatalkan. Berkas lampiran dibaca dari `<dir>/files/`.
 * Berkas yang disalin ke disk tidak ikut dibatalkan oleh rollback (nama tetap, aman ditimpa).
 */
final class LegacyMigrateMinor extends Command
{
    protected $signature = 'legacy:migrate-minor {dir : Folder potret JSON} {--dry-run : Jalankan lalu batalkan}';

    protected $description = 'Impor aset, buku, armada, helpdesk, izin, modul ajar, rapat, koperasi dari potret aplikasi lama (ADR-064)';

    /** @var array<string, int|string> */
    private array $count = [];

    private string $dir = '';

    private int $actorId = 0;

    private int $yearId = 0;

    /** @var array<string, int> */
    private array $units = [];

    /** @var array<string, int> */
    private array $userByName = [];

    /** @var array<string, int> */
    private array $userByPhone = [];

    /** @var array<string, int> */
    private array $studentByNis = [];

    public function handle(): int
    {
        $this->dir = rtrim((string) $this->argument('dir'), '/');

        DB::beginTransaction();

        try {
            $this->prepare();
            $this->assets();
            $this->books();
            $this->vehicles();
            $this->helpdesk();
            $this->staffLeaves();
            $this->studentLeaves();
            $this->teachingModules();
            $this->meetings();
            $this->cooperative();
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage());
            $this->line($e->getFile().':'.$e->getLine());

            return self::FAILURE;
        }

        foreach ($this->count as $k => $v) {
            $this->line(sprintf('  %-48s %s', $k, $v));
        }

        if ($this->option('dry-run')) {
            DB::rollBack();
            $this->warn('DRY RUN: dibatalkan.');
        } else {
            DB::commit();
            $this->info('Selesai, tersimpan.');
        }

        return self::SUCCESS;
    }

    private function bump(string $k): void
    {
        $this->count[$k] = (int) ($this->count[$k] ?? 0) + 1;
    }

    /** @return array<mixed> */
    private function load(string $name): array
    {
        $path = "{$this->dir}/{$name}.json";
        if (! is_file($path)) {
            throw new RuntimeException("Berkas potret tidak ada: {$name}.json");
        }

        return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }

    private function prepare(): void
    {
        $this->units = array_map('intval', DB::table('units')->pluck('id', 'code')->all());
        $this->actorId = (int) DB::table('users')->where('username', 'dikolaka')->value('id');
        $this->yearId = (int) DB::table('academic_years')->where('is_active', true)->value('id');
        $this->studentByNis = array_map('intval', DB::table('students')->pluck('id', 'nis')->all());
        foreach (DB::table('users')->get(['id', 'name', 'phone']) as $u) {
            $this->userByName[mb_strtolower(trim((string) $u->name))] ??= (int) $u->id;
            if ($u->phone !== null) {
                $this->userByPhone[(string) $u->phone] ??= (int) $u->id;
            }
        }
    }

    private function unitId(string $text): int
    {
        foreach (['TPQ', 'RA', 'MI'] as $code) {
            if (str_starts_with(strtoupper(trim($text)), $code)) {
                return $this->units[$code];
            }
        }

        throw new RuntimeException("Unit tidak dikenali: {$text}");
    }

    private function stamp(mixed $v): string
    {
        return $v === null || $v === '' ? now()->toDateTimeString() : date('Y-m-d H:i:s', (int) strtotime((string) $v));
    }

    private function day(mixed $v): string
    {
        return substr($this->stamp($v), 0, 10);
    }

    private function copyFile(string $legacyPath, string $dest): ?string
    {
        $src = $this->dir.'/files/'.basename($legacyPath);
        if (! is_file($src)) {
            $this->bump('lampiran hilang di sumber');

            return null;
        }
        Storage::disk('local')->put($dest, (string) file_get_contents($src));
        $this->bump('lampiran disalin');

        return $dest;
    }

    private function assets(): void
    {
        foreach ($this->load('fasilitas__inventaris-aset') as $r) {
            DB::table('inventory_assets')->insert([
                'unit_id' => $this->unitId((string) $r['unit_name']), 'code' => (string) $r['serial_number'],
                'name' => (string) $r['asset_name'], 'category' => 'Inventaris',
                'location' => trim($r['room_name'].' — '.$r['building_name']), 'quantity' => 1,
                'condition' => 'good', 'created_at' => $this->stamp($r['created_at']), 'updated_at' => now(),
            ]);
            $this->bump('aset');
        }
    }

    private function books(): void
    {
        $cats = [];
        foreach ($this->load('fasilitas__master-book-categories') as $c) {
            $name = (string) $c['name'];
            $cats[(int) $c['id']] = (int) (DB::table('book_categories')->where('name', $name)->value('id')
                ?? DB::table('book_categories')->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]));
            $this->bump('kategori buku');
        }
        foreach ($this->load('fasilitas__katalog-buku') as $b) {
            $cat = $cats[(int) $b['book_category_id']] ?? null;
            if ($cat === null) {
                $this->bump('buku dilewati (kategori tidak dikenali)');

                continue;
            }
            DB::table('books')->insert([
                'unit_id' => $this->unitId((string) $b['unit_name']), 'book_category_id' => $cat,
                'code' => (string) $b['barcode'], 'title' => (string) $b['title'], 'author' => $b['author'] ?: null,
                'stock' => 1, 'available_stock' => 1, 'created_at' => $this->stamp($b['created_at']), 'updated_at' => now(),
            ]);
            $this->bump('buku');
        }
    }

    private function vehicles(): void
    {
        foreach ($this->load('fasilitas__master-armada') as $v) {
            DB::table('transport_vehicles')->insert([
                'unit_id' => $this->unitId((string) $v['unit_name']), 'code' => 'ARM-'.$v['id'],
                'plate_number' => 'Belum diisi', 'name' => (string) $v['name'], 'driver_name' => (string) $v['driver_name'],
                'capacity' => (int) $v['capacity'], 'is_active' => true,
                'created_at' => $this->stamp($v['created_at']), 'updated_at' => now(),
            ]);
            $this->bump('armada');
        }
    }

    private function helpdesk(): void
    {
        $parentUser = $this->parentUsers();
        foreach ($this->load('helpdesk__tiket-masuk') as $t) {
            $reporter = $parentUser[(int) $t['parent_id']] ?? $this->userByPhone[(string) $t['parent_phone']] ?? $this->actorId;
            DB::table('helpdesk_tickets')->insert([
                'unit_id' => $this->unitId((string) $t['unit_name']),
                'ticket_code' => 'TKT-'.date('Ymd', (int) strtotime($this->stamp($t['created_at']))).'-L'.str_pad((string) $t['id'], 3, '0', STR_PAD_LEFT),
                'reporter_user_id' => $reporter, 'category' => mb_substr((string) $t['category'], 0, 60),
                'priority' => 'normal', 'subject' => (string) $t['subject'], 'description' => (string) $t['complain_text'],
                'status' => 'open', 'created_at' => $this->stamp($t['created_at']), 'updated_at' => now(),
            ]);
            $this->bump('tiket helpdesk');
        }
    }

    /** @return array<int, int> legacy parent user id => new user id */
    private function parentUsers(): array
    {
        $map = [];
        foreach ($this->load('pengguna__orang-tua') as $o) {
            $phone = (string) preg_replace('/\D/', '', (string) $o['phone']);
            if ($phone !== '' && isset($this->userByPhone[$phone])) {
                $map[(int) $o['id']] = $this->userByPhone[$phone];
            }
        }

        return $map;
    }

    private function staffLeaves(): void
    {
        foreach ($this->load('absensi__pengajuan-izin-pegawai') as $r) {
            $user = $this->userByName[mb_strtolower(trim((string) $r['employee_name']))] ?? null;
            if ($user === null) {
                $this->bump('izin pegawai dilewati (pegawai tidak dikenali)');

                continue;
            }
            $status = match ((string) $r['status']) {
                'Disetujui' => 'approved', 'Ditolak' => 'rejected', default => 'pending',
            };
            DB::table('staff_leave_requests')->insert([
                'user_id' => $user, 'type' => (string) $r['permit_type'] === 'Sakit' ? 'sick' : 'leave',
                'starts_on' => $this->day($r['start_date']), 'ends_on' => $this->day($r['end_date']),
                'reason' => trim((string) $r['reason']) !== '' ? (string) $r['reason'] : '-', 'status' => $status,
                'decided_by' => $status === 'pending' ? null : $this->actorId,
                'decided_at' => $status === 'pending' ? null : $this->stamp($r['updated_at']),
                'created_at' => $this->stamp($r['created_at']), 'updated_at' => now(),
            ]);
            $this->bump("izin pegawai ($status)");
        }
    }

    private function studentLeaves(): void
    {
        $parentUser = $this->parentUsers();
        foreach ($this->load('absensi__pengajuan-izin') as $r) {
            $student = $this->studentByNis[(string) $r['nis']] ?? null;
            if ($student === null) {
                $this->bump('izin siswa dilewati (siswa tidak dikenali)');

                continue;
            }
            $requester = $parentUser[(int) $r['parent_id']]
                ?? DB::table('guardian_student')->join('guardians', 'guardians.id', '=', 'guardian_student.guardian_id')
                    ->where('guardian_student.student_id', $student)->orderByDesc('guardian_student.is_primary')->value('guardians.user_id')
                ?? $this->actorId;
            $attachment = ! empty($r['doctor_letter_file'])
                ? $this->copyFile((string) $r['doctor_letter_file'], 'leave-attachments/legacy-'.basename((string) $r['doctor_letter_file']))
                : null;
            DB::table('leave_requests')->insert([
                'student_id' => $student, 'requested_by' => (int) $requester,
                'type' => (string) $r['permit_type'] === 'Sakit' ? 'sick' : 'excused',
                'starts_on' => $this->day($r['start_date']), 'ends_on' => $this->day($r['end_date']),
                'reason' => trim((string) $r['reason']) !== '' ? (string) $r['reason'] : '-',
                'attachment_path' => $attachment, 'status' => 'approved', 'decided_by' => $this->actorId,
                'decided_at' => $this->stamp($r['updated_at']),
                'created_at' => $this->stamp($r['created_at']), 'updated_at' => now(),
            ]);
            $this->bump('izin siswa (disetujui)');
        }
    }

    private function teachingModules(): void
    {
        foreach ($this->load('akademik__supervisi-modul') as $m) {
            $teacher = $this->userByName[mb_strtolower(trim((string) $m['teacher_name']))] ?? null;
            if ($teacher === null) {
                $this->bump('modul ajar dilewati (guru tidak dikenali)');

                continue;
            }
            $path = $this->copyFile((string) $m['file_path'], 'teaching-modules/legacy-'.basename((string) $m['file_path']));
            if ($path === null) {
                $this->bump('modul ajar dilewati (berkas hilang)');

                continue;
            }
            DB::table('teaching_modules')->insert([
                'unit_id' => $this->unitId((string) $m['unit_name']), 'academic_year_id' => $this->yearId, 'user_id' => $teacher,
                'week_number' => (int) $m['week'], 'title' => (string) $m['title'], 'file_path' => $path,
                'original_name' => (string) preg_replace('/^\d+_/', '', basename((string) $m['file_path'])), 'status' => 'pending',
                'created_at' => $this->stamp($m['created_at']), 'updated_at' => now(),
            ]);
            $this->bump('modul ajar');
        }
    }

    private function meetings(): void
    {
        foreach ($this->load('pengguna__undangan-rapat') as $m) {
            DB::table('meetings')->insert([
                'unit_id' => null,
                'title' => (string) $m['agenda'], 'held_on' => $this->day($m['date']),
                'audience' => match (true) {
                    stripos((string) $m['target_group'], 'wali kelas') !== false => 'homeroom',
                    stripos((string) $m['target_group'], 'musyrif') !== false => 'musyrif',
                    stripos((string) $m['target_group'], 'guru') !== false => 'teachers',
                    stripos((string) $m['target_group'], 'admin') !== false => 'administration',
                    default => 'all_staff',
                }, 'minutes' => $m['notulen'] ?: null,
                'created_by' => $this->actorId, 'created_at' => $this->stamp($m['created_at']), 'updated_at' => now(),
            ]);
            $this->bump('rapat');
        }
    }

    private function cooperative(): void
    {
        foreach ($this->load('fasilitas__cooperative-products') as $p) {
            $unit = $this->unitId((string) $p['unit_name']);
            $cat = DB::table('product_categories')->where(['unit_id' => $unit, 'module' => 'koperasi', 'name' => (string) $p['category_name']])->value('id');
            if ($cat === null) {
                $this->bump('produk koperasi dilewati (kategori tidak dikenali)');

                continue;
            }
            DB::table('cooperative_products')->insert([
                'unit_id' => $unit, 'product_category_id' => $cat, 'name' => (string) $p['name'],
                'size' => (string) $p['size'], 'price' => (int) round((float) $p['price']), 'stock' => (int) $p['stock'],
                'is_active' => true, 'created_at' => $this->stamp($p['created_at']), 'updated_at' => now(),
            ]);
            $this->bump('produk koperasi');
        }
    }
}
