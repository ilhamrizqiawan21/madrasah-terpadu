<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengumuman umum PPDB per gelombang dari panitia (ADR-052 revisi 1, T-2205).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppdb_announcements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ppdb_wave_id')->constrained('ppdb_waves')->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('body');
            $table->dateTime('published_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['ppdb_wave_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppdb_announcements');
    }
};
