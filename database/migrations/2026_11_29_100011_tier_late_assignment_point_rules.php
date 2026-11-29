<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Potongan poin tugas terlambat bertingkat menurut lama keterlambatan. */
return new class extends Migration
{
    private const TIERS = [
        'TGS-TELAT' => ['Terlambat mengumpulkan tugas (s.d. 1 hari)', 'Ringan', 5],
        'TGS-TELAT-2' => ['Terlambat mengumpulkan tugas (2–3 hari)', 'Sedang', 10],
        'TGS-TELAT-3' => ['Terlambat mengumpulkan tugas (lebih dari 3 hari)', 'Berat', 15],
    ];

    public function up(): void
    {
        foreach (self::TIERS as $code => [$name, $level, $points]) {
            $exists = DB::table('point_rules')->whereNull('unit_id')->where('code', $code);
            if ($exists->exists()) {
                $exists->update(['name' => $name, 'updated_at' => now()]);

                continue;
            }
            DB::table('point_rules')->insert([
                'unit_id' => null, 'code' => $code, 'name' => $name, 'category' => 'violation',
                'level' => $level, 'points' => $points, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('point_rules')->whereNull('unit_id')->whereIn('code', ['TGS-TELAT-2', 'TGS-TELAT-3'])->delete();
    }
};
