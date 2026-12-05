<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-060: hasil seleksi gelombang bertahap diumumkan per pendaftar. Null = belum diumumkan
 * (gelombang legacy tetap memakai `ppdb_waves.announced_at`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_applicants', function (Blueprint $table): void {
            $table->timestamp('result_announced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_applicants', function (Blueprint $table): void {
            $table->dropColumn('result_announced_at');
        });
    }
};
