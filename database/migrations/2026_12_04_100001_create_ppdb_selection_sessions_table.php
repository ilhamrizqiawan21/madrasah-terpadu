<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->string('flow', 20)->default('legacy');
            $table->dateTime('selection_booking_deadline')->nullable();
        });

        Schema::create('ppdb_selection_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ppdb_wave_id')->constrained('ppdb_waves')->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['ppdb_wave_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppdb_selection_sessions');
        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->dropColumn(['flow', 'selection_booking_deadline']);
        });
    }
};
