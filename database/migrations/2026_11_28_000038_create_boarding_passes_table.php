<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boarding_passes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('reason', 255);
            $table->string('pickup_name', 120);
            $table->string('pickup_relation', 60)->nullable();
            $table->date('departure_date');
            $table->date('expected_return_date');
            $table->timestamp('returned_at')->nullable();
            $table->string('status', 20)->default('out')->index();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['unit_id', 'status', 'departure_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('boarding_passes');
    }
};
