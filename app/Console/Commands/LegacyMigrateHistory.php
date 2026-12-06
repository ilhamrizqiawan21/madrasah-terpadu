<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Tahap lanjutan migrasi (ADR-064): ekskul + anggota dan kamar asrama, dari potret JSON yang sama dengan `legacy:migrate`.
 * Idempoten; siswa dipetakan lewat NIS. Tahfidz, presensi, bank soal, hasil ujian sengaja belum (pemetaannya menyusut
 * informasi dan menunggu keputusan pemilik).
 *
 *   php artisan legacy:migrate-history ~/legacy-import/segar-20261206 --dry-run
 */
final class LegacyMigrateHistory extends Command
{
    protected $signature = 'legacy:migrate-history {dir : Folder potret JSON} {--dry-run : Jalankan lalu batalkan}';

    protected $description = 'Impor ekskul, anggota ekskul, dan kamar asrama dari potret aplikasi lama (ADR-064)';

    /** @var array<string, int> */
    private array $count = [];

    public function handle(): int
    {
        $dir = rtrim((string) $this->argument('dir'), '/');

        DB::beginTransaction();

        try {
            $units = DB::table('units')->pluck('id', 'code')->all();
            $yearId = (int) DB::table('academic_years')->where('is_active', true)->value('id');
            $nisById = collect($this->load($dir, 'pengguna__siswa-aktif'))->pluck('nis', 'id')->all();
            $studentByNis = DB::table('students')->pluck('id', 'nis')->all();

            $this->extracurriculars($dir, $units, $yearId, $nisById, $studentByNis);
            $this->dormitory($dir, $units);
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($this->count as $k => $v) {
            $this->line(sprintf('  %-36s %d', $k, $v));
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
        $this->count[$k] = ($this->count[$k] ?? 0) + 1;
    }

    /** @return array<mixed> */
    private function load(string $dir, string $name): array
    {
        $path = "{$dir}/{$name}.json";
        if (! is_file($path)) {
            throw new RuntimeException("Berkas potret tidak ada: {$name}.json");
        }

        return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param  array<string, int>  $units */
    private function unitId(array $units, string $text): int
    {
        foreach (['TPQ', 'RA', 'MI'] as $code) {
            if (str_starts_with(strtoupper(trim($text)), $code)) {
                return (int) $units[$code];
            }
        }

        throw new RuntimeException("Unit tidak dikenali: {$text}");
    }

    /**
     * @param  array<string, int>  $units
     * @param  array<int, string>  $nisById
     * @param  array<string, int>  $studentByNis
     */
    private function extracurriculars(string $dir, array $units, int $yearId, array $nisById, array $studentByNis): void
    {
        $ids = [];
        foreach ($this->load($dir, 'akademik__master-ekskul') as $m) {
            $unit = $this->unitId($units, (string) $m['unit_name']);
            $key = ['unit_id' => $unit, 'name' => (string) $m['name']];
            $existing = DB::table('extracurriculars')->where($key)->value('id');
            if ($existing === null) {
                $existing = DB::table('extracurriculars')->insertGetId($key + [
                    'coach_type' => 'external', 'coach_name' => $m['instructor_name'] ?: null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->bump('ekskul');
            }
            $ids[(int) $m['id']] = (int) $existing;
        }

        foreach ($this->load($dir, 'akademik__ekstrakurikuler') as $r) {
            $ekskul = $ids[(int) $r['extracurricular_id']] ?? null;
            $studentId = $studentByNis[$nisById[(int) $r['student_id']] ?? ''] ?? ($studentByNis[(string) ($r['nis'] ?? '')] ?? null);
            if ($ekskul === null || $studentId === null) {
                $this->bump('anggota ekskul dilewati');

                continue;
            }
            $where = ['extracurricular_id' => $ekskul, 'student_id' => $studentId, 'academic_year_id' => $yearId];
            if (DB::table('extracurricular_members')->where($where)->exists()) {
                continue;
            }
            DB::table('extracurricular_members')->insert($where + [
                'grade' => in_array($r['grade'], ['A', 'B', 'C', 'D'], true) ? $r['grade'] : null,
                'notes' => ($r['description'] ?? null) ?: null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->bump('anggota ekskul');
        }
    }

    /** @param array<string, int> $units */
    private function dormitory(string $dir, array $units): void
    {
        $data = $this->load($dir, 'kesiswaan__kamar-asrama');
        /** @var array{buildings: list<array<string, mixed>>, rooms: list<array<string, mixed>>} $data */
        $buildings = collect($data['buildings'])->keyBy('id');
        foreach ($data['rooms'] as $r) {
            $b = $buildings->get($r['dorm_building_id']);
            if ($b === null) {
                $this->bump('kamar dilewati');

                continue;
            }
            $key = ['unit_id' => (int) $units['MI'], 'name' => (string) $r['room_number'], 'building' => (string) $b['name']];
            if (DB::table('dormitory_rooms')->where($key)->exists()) {
                continue;
            }
            DB::table('dormitory_rooms')->insert($key + [
                'gender' => $b['gender_target'] === 'P' ? 'P' : 'L', 'capacity' => (int) $r['capacity'],
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->bump('kamar asrama');
        }
    }
}
