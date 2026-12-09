<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-077: tarif per JP berlaku otomatis menurut unit dan status ikatan kerja (kosong = semua status).
        Schema::table('jp_rates', function (Blueprint $table): void {
            $table->string('employment_status', 10)->nullable()->after('unit_id');
        });
    }

    public function down(): void
    {
        Schema::table('jp_rates', function (Blueprint $table): void {
            $table->dropColumn('employment_status');
        });
    }
};
