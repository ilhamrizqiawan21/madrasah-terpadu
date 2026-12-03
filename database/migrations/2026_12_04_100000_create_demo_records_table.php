<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan setiap baris data contoh (dummy) yang diisi `app:demo-fill`, agar `app:demo-purge`
 * bisa menghapusnya tepat tanpa menyentuh data asli klien.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_records', function (Blueprint $table): void {
            $table->id();
            $table->string('batch', 40)->index();
            $table->string('table_name', 64);
            $table->unsignedBigInteger('record_id');
            $table->timestamp('created_at')->nullable();
            $table->unique(['table_name', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_records');
    }
};
