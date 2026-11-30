<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-Rapor format RDM (ADR-043, T-1801): nilai per penugasan mengajar, kiriman guru,
 * kehadiran & catatan wali kelas, kunci kelas, dan pengaturan cetak.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_configs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teaching_assignment_id')->unique()->constrained('teaching_assignments')->cascadeOnDelete();
            $table->unsignedTinyInteger('kktp')->default(70);
            $table->unsignedSmallInteger('mid_weight_summative')->default(50);
            $table->unsignedSmallInteger('mid_weight_test')->default(50);
            $table->unsignedSmallInteger('final_weight_summative')->default(50);
            $table->unsignedSmallInteger('final_weight_mid_test')->default(0);
            $table->unsignedSmallInteger('final_weight_final_test')->default(50);
            $table->timestamps();
        });

        Schema::create('assessment_scopes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teaching_assignment_id')->constrained('teaching_assignments')->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->foreignId('learning_objective_id')->nullable()->constrained('learning_objectives')->nullOnDelete();
            $table->string('summary', 500);
            $table->unsignedTinyInteger('kktp');
            $table->boolean('include_in_mid')->default(true);
            $table->timestamps();
            $table->unique(['teaching_assignment_id', 'sequence']);
        });

        Schema::create('summative_scores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_scope_id')->constrained('assessment_scopes')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->decimal('score', 5, 2)->nullable();
            $table->timestamps();
            $table->unique(['assessment_scope_id', 'student_id']);
            $table->index('student_id');
        });

        Schema::create('test_scores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teaching_assignment_id')->constrained('teaching_assignments')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->string('term', 10);
            $table->decimal('score', 5, 2)->nullable();
            $table->timestamps();
            $table->unique(['teaching_assignment_id', 'student_id', 'term']);
            $table->index('student_id');
        });

        Schema::create('grade_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teaching_assignment_id')->constrained('teaching_assignments')->restrictOnDelete();
            $table->string('term', 10);
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->unique(['teaching_assignment_id', 'term']);
        });

        Schema::create('competency_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teaching_assignment_id')->constrained('teaching_assignments')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->string('term', 10);
            $table->string('description', 300);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['teaching_assignment_id', 'student_id', 'term'], 'competency_overrides_unique');
        });

        Schema::create('report_homeroom_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_id')->constrained('classrooms')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->string('term', 10);
            $table->unsignedSmallInteger('sick')->default(0);
            $table->unsignedSmallInteger('permit')->default(0);
            $table->unsignedSmallInteger('absent')->default(0);
            $table->text('note')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['classroom_id', 'student_id', 'term'], 'report_homeroom_records_unique');
        });

        Schema::create('report_locks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_id')->constrained('classrooms')->restrictOnDelete();
            $table->string('term', 10);
            $table->foreignId('locked_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('locked_at');
            $table->timestamps();
            $table->unique(['classroom_id', 'term']);
        });

        Schema::create('report_print_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->string('term', 10);
            $table->string('title', 150);
            $table->string('place', 60)->nullable();
            $table->date('printed_on')->nullable();
            $table->string('paper', 5)->default('a4');
            $table->boolean('show_parent_response')->default(true);
            $table->timestamps();
            $table->unique(['unit_id', 'academic_year_id', 'term'], 'report_print_settings_unique');
        });

        Schema::table('subjects', function (Blueprint $table): void {
            $table->string('report_group', 100)->nullable()->after('category');
            $table->unsignedSmallInteger('report_position')->default(0)->after('report_group');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table): void {
            $table->dropColumn(['report_group', 'report_position']);
        });

        foreach (['report_print_settings', 'report_locks', 'report_homeroom_records', 'competency_overrides', 'grade_submissions', 'test_scores', 'summative_scores', 'assessment_scopes', 'grading_configs'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
