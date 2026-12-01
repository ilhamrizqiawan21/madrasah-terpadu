<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asal Jumlah JP di slip gaji (ADR-044): `schedule` = dari jadwal mengajar, `previous` = disalin
 * dari slip bulan lalu, `manual` = diketik bendahara. Dipakai untuk peringatan selisih dengan
 * jadwal dan agar guru yang dicabut dari jadwal tidak terus dibayar JP lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_slips', function (Blueprint $table): void {
            $table->string('teaching_hours_source', 16)->nullable()->after('teaching_hours');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_slips', function (Blueprint $table): void {
            $table->dropColumn('teaching_hours_source');
        });
    }
};
