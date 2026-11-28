<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dormitory_rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('building', 80)->nullable();
            $table->string('gender', 1);
            $table->unsignedSmallInteger('capacity');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['unit_id', 'name']);
        });

        Schema::create('dormitory_placements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dormitory_room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('placed_on');
            $table->date('left_on')->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('placed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['dormitory_room_id', 'left_on']);
            $table->index(['student_id', 'left_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dormitory_placements');
        Schema::dropIfExists('dormitory_rooms');
    }
};
