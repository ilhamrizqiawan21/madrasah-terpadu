<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-059: rincian komponen uang pangkal per kelamin dan nominal SPP bulan pertama yang diketik panitia.
 * Rincian dibekukan ke tagihan saat terbit agar perubahan berikutnya tidak menyentuh tagihan lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->json('entrance_components')->nullable();
            $table->unsignedBigInteger('spp_amount')->nullable();
        });

        Schema::table('ppdb_entrance_bills', function (Blueprint $table): void {
            $table->json('entrance_lines')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_entrance_bills', function (Blueprint $table): void {
            $table->dropColumn('entrance_lines');
        });

        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->dropColumn(['entrance_components', 'spp_amount']);
        });
    }
};
