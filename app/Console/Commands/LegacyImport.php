<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Impor data master dari aplikasi lama (amaljayaberkah.id) ke aplikasi ini.
 * Idempoten: aman dijalankan berulang. Pakai --dry-run untuk melihat jumlahnya tanpa menulis.
 *
 *   php artisan legacy:import --dry-run
 *   php artisan legacy:import
 */
class LegacyImport extends Command
{
    protected $signature = 'legacy:import {--dry-run : Tampilkan jumlah saja, batalkan semua perubahan}';

    protected $description = 'Impor struktur sekolah dan katalog kantin dari aplikasi lama (database/data/legacy-masters.json)';

    /** @var array<string, int> */
    private array $count = [];

    public function handle(): int
    {
        $path = database_path('data/legacy-masters.json');
        $d = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        DB::beginTransaction();

        try {
            $units = DB::table('units')->pluck('id', 'code')->all();
            foreach (['MI', 'RA', 'TPQ'] as $code) {
                if (! isset($units[$code])) {
                    throw new RuntimeException("Unit {$code} belum ada. Jalankan: php artisan db:seed --class=ProductionSeeder");
                }
            }

            $yearId = $this->academicYear();
            $this->buildings($d, $units);
            $this->classStructure($d, $units, $yearId);
            $this->subjects($d, $units);
            $this->lessonPeriods($d, $units);
            $this->canteen($d, $units);
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($this->count as $k => $n) {
            $this->line(str_pad($k, 22).$n);
        }

        if ($this->option('dry-run')) {
            DB::rollBack();
            $this->warn('Dry run: tidak ada yang disimpan.');
        } else {
            DB::commit();
            $this->info('Selesai.');
        }

        return self::SUCCESS;
    }

    private function bump(string $key): void
    {
        $this->count[$key] = ($this->count[$key] ?? 0) + 1;
    }

    private function academicYear(): int
    {
        $active = DB::table('academic_years')->where('is_active', true)->value('id');
        if ($active) {
            return (int) $active;
        }

        $id = DB::table('academic_years')->where(['name' => '2026/2027', 'semester' => 'ganjil'])->value('id');
        if ($id) {
            return (int) $id;
        }

        $this->bump('tahun_ajaran');

        return (int) DB::table('academic_years')->insertGetId([
            'name' => '2026/2027', 'semester' => 'ganjil',
            'starts_on' => '2026-07-13', 'ends_on' => '2026-12-19',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, int>  $units
     */
    private function buildings(array $d, array $units): void
    {
        $buildingIds = [];
        foreach ($d['gedung'] as [$code, $name, $unit]) {
            $key = ['unit_id' => $units[$unit], 'code' => $code];
            $exists = DB::table('buildings')->where($key)->exists();
            DB::table('buildings')->updateOrInsert($key, ['name' => $name, 'updated_at' => now()] + ($exists ? [] : ['created_at' => now()]));
            $buildingIds[$code] = (int) DB::table('buildings')->where($key)->value('id');
            $exists || $this->bump('gedung');
        }

        foreach ($d['ruangan'] as [$bCode, $name, $code, $cap]) {
            $key = ['building_id' => $buildingIds[$bCode], 'code' => $code];
            $exists = DB::table('rooms')->where($key)->exists();
            DB::table('rooms')->updateOrInsert($key, ['name' => $name, 'capacity' => $cap, 'updated_at' => now()] + ($exists ? [] : ['created_at' => now()]));
            $exists || $this->bump('ruangan');
        }
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, int>  $units
     */
    private function classStructure(array $d, array $units, int $yearId): void
    {
        foreach ($d['rombel'] as [$name, $unit]) {
            $key = ['unit_id' => $units[$unit], 'name' => $name];
            if (! DB::table('class_groups')->where($key)->exists()) {
                DB::table('class_groups')->insert($key + ['created_at' => now(), 'updated_at' => now()]);
                $this->bump('rombel');
            }
        }

        foreach ($d['jurusan'] as [$name, $unit]) {
            $key = ['unit_id' => $units[$unit], 'name' => $name];
            if (! DB::table('majors')->where($key)->exists()) {
                DB::table('majors')->insert($key + ['created_at' => now(), 'updated_at' => now()]);
                $this->bump('jurusan');
            }
        }

        $order = 0;
        foreach ($d['kelas'] as [$grade, $group, $unit, $cap]) {
            $order++;
            $gl = ['unit_id' => $units[$unit], 'name' => $grade];
            if (! DB::table('grade_levels')->where($gl)->exists()) {
                DB::table('grade_levels')->insert($gl + ['sort_order' => $order, 'created_at' => now(), 'updated_at' => now()]);
                $this->bump('tingkat_kelas');
            }

            // Nama rombel harus unik per unit+tahun ajaran: "1-A" untuk MI, "0 Kecil"/"Reguler" untuk RA/TPQ.
            $gradeShort = trim((string) preg_replace('/^Kelas\s+/i', '', $grade));
            $name = $unit === 'MI' ? "{$gradeShort}-{$group}" : $group;
            $key = ['academic_year_id' => $yearId, 'unit_id' => $units[$unit], 'name' => $name];
            if (! DB::table('classrooms')->where($key)->exists()) {
                DB::table('classrooms')->insert($key + [
                    'grade' => mb_substr($gradeShort, 0, 10), 'capacity' => $cap,
                    'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->bump('rombel_kelas');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, int>  $units
     */
    private function subjects(array $d, array $units): void
    {
        foreach ($d['mapel'] as [$code, $name, $cat, $unit]) {
            $key = ['unit_id' => $units[$unit], 'code' => mb_substr(trim($code), 0, 20)];
            if (! DB::table('subjects')->where($key)->exists()) {
                DB::table('subjects')->insert($key + [
                    'name' => $name, 'category' => $cat === 'Nasional' ? 'national' : 'local',
                    'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->bump('mapel');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, int>  $units
     */
    private function lessonPeriods(array $d, array $units): void
    {
        foreach ($d['jam_pelajaran'] as [$scope, $order, $name, $start, $end, $kind]) {
            $unit = $scope === 'RA' ? 'RA' : 'MI';
            $key = ['unit_id' => $units[$unit], 'weekday' => null, 'name' => $name];
            if (! DB::table('lesson_periods')->where('unit_id', $key['unit_id'])->whereNull('weekday')->where('name', $name)->exists()) {
                DB::table('lesson_periods')->insert([
                    'unit_id' => $units[$unit], 'weekday' => null, 'name' => $name,
                    'starts_at' => $start, 'ends_at' => $end, 'kind' => $kind === 'pelajaran' ? 'lesson' : 'break',
                    'sort_order' => $order, 'is_break' => $kind !== 'pelajaran',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->bump('jam_pelajaran');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, int>  $units
     */
    private function canteen(array $d, array $units): void
    {
        $catIds = [];
        foreach ($d['kategori_produk'] as [$name, $module, $unit]) {
            $key = ['unit_id' => $units[$unit], 'module' => $module, 'name' => $name];
            if (! DB::table('product_categories')->where($key)->exists()) {
                DB::table('product_categories')->insert($key + ['created_at' => now(), 'updated_at' => now()]);
                $this->bump('kategori_produk');
            }
            $catIds[$name] = (int) DB::table('product_categories')->where($key)->value('id');
        }

        foreach ($d['produk_kantin'] as [$name, $cat, $price, $stock]) {
            $key = ['unit_id' => $units['MI'], 'name' => $name];
            if (! DB::table('canteen_products')->where($key)->exists()) {
                DB::table('canteen_products')->insert($key + [
                    'product_category_id' => $catIds[$cat], 'price' => $price, 'stock' => $stock,
                    'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->bump('menu_kantin');
            }
        }
    }
}
