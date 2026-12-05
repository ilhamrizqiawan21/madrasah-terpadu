<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batas usia calon siswa per gelombang (ADR-054 tambahan 2026-12-05), dihitung dalam bulan
 * per tanggal mulai tahun ajaran gelombang. Diisi bebas oleh panitia; kosong = tanpa batas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->unsignedSmallInteger('min_age_months')->nullable();
            $table->unsignedSmallInteger('max_age_months')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->dropColumn(['min_age_months', 'max_age_months']);
        });
    }
};
