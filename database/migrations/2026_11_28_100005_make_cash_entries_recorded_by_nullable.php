<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Posting otomatis dari Midtrans tidak punya petugas: recorded_by kosong = "Sistem".
        Schema::table('cash_entries', function (Blueprint $table): void {
            $table->foreignId('recorded_by')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('cash_entries', function (Blueprint $table): void {
            $table->foreignId('recorded_by')->nullable(false)->change();
        });
    }
};
