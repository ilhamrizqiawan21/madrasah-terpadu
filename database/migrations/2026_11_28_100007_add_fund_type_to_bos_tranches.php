<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paritas aplikasi lama: jenis dana BOS (Reguler, Kinerja, Afirmasi, BPOPP) per pencairan.
        Schema::table('bos_tranches', function (Blueprint $table): void {
            $table->string('fund_type', 20)->default('reguler')->after('fiscal_year');
        });
    }

    public function down(): void
    {
        Schema::table('bos_tranches', function (Blueprint $table): void {
            $table->dropColumn('fund_type');
        });
    }
};
