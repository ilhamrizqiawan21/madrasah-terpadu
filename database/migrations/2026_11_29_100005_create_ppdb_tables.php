<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppdb_waves', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedInteger('quota');
            $table->unsignedInteger('form_fee')->default(0);
            $table->text('requirements')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['unit_id', 'academic_year_id', 'name']);
        });

        Schema::create('ppdb_applicants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('ppdb_wave_id')->constrained('ppdb_waves')->restrictOnDelete();
            $table->string('registration_number', 20)->unique();
            $table->string('nisn', 10)->nullable();
            $table->string('name', 100);
            $table->string('gender', 1);
            $table->string('birth_place', 60)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('religion', 20)->nullable();
            $table->string('family_card_number', 16)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('father_name', 100)->nullable();
            $table->string('father_occupation', 60)->nullable();
            $table->string('mother_name', 100)->nullable();
            $table->string('mother_occupation', 60)->nullable();
            $table->string('parent_phone', 20)->nullable();
            $table->string('guardian_type', 10)->default('father');
            $table->string('guardian_name', 100)->nullable();
            $table->string('guardian_relation', 10)->nullable();
            $table->string('guardian_phone', 20)->nullable();
            $table->json('sibling_student_ids')->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->string('status', 12)->default('registered');
            $table->unsignedInteger('fee_amount')->default(0);
            $table->dateTime('fee_paid_at')->nullable();
            $table->foreignId('fee_received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('academic_score')->nullable();
            $table->unsignedTinyInteger('interview_score')->nullable();
            $table->string('decision', 10)->default('pending');
            $table->text('decision_note')->nullable();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->dateTime('converted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['unit_id', 'status']);
            $table->index(['ppdb_wave_id', 'decision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppdb_applicants');
        Schema::dropIfExists('ppdb_waves');
    }
};
