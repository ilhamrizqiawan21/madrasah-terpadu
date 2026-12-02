<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ADR-048 butir 4: aturan bawaan yang sudah ada sebelum kolom `severity` terisi 'ringan' otomatis.
 * Tingkat saran untuk tiga aturan bawaan diisi di sini agar wali tetap diberi tahu. Aman dijalankan
 * sekali: kolom baru, belum ada pilihan admin yang bisa tertimpa.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('point_rules')
            ->whereNull('unit_id')
            ->where('category', 'violation')
            ->whereIn('code', ['P-01', 'P-02', 'P-04'])
            ->where('severity', 'ringan')
            ->update(['severity' => 'sedang']);
    }

    public function down(): void
    {
        // Tidak dibalik: tingkat tidak bisa dibedakan dari pilihan admin sesudahnya.
    }
};
