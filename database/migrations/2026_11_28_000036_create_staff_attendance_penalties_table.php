<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_attendance_penalties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('kind', 20);
            $table->unsignedSmallInteger('min_minutes')->default(0);
            $table->unsignedInteger('amount');
            $table->boolean('is_active')->default(true);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['unit_id', 'name'], 'staff_penalty_unit_name_unique');
            $table->index(['unit_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_attendance_penalties');
    }
};
