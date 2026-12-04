<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table): void {
            $table->string('remedial_cap_mode', 20)->default('tanpa_batas')->after('is_active');
        });

        Schema::create('remedial_programs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teaching_assignment_id')->constrained('teaching_assignments')->cascadeOnDelete();
            $table->string('term', 10);
            $table->string('component', 16);
            $table->foreignId('assessment_scope_id')->nullable()->constrained('assessment_scopes')->cascadeOnDelete();
            $table->string('method', 20);
            $table->date('scheduled_on')->nullable();
            $table->foreignId('exam_id')->nullable()->constrained('exams')->nullOnDelete();
            $table->text('instructions')->nullable();
            $table->string('status', 16)->default('berjalan');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['teaching_assignment_id', 'term', 'component'], 'remedial_prog_assign_term_comp_idx');
        });

        Schema::create('remedial_participants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('remedial_program_id')->constrained('remedial_programs')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('original_score', 5, 2)->nullable();
            $table->decimal('remedial_score', 5, 2)->nullable();
            $table->decimal('applied_score', 5, 2)->nullable();
            $table->unsignedTinyInteger('attempt')->default(1);
            $table->string('status', 16)->default('menunggu');
            $table->text('note')->nullable();
            $table->text('guidance_note')->nullable();
            $table->foreignId('scored_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('scored_at')->nullable();
            $table->timestamps();

            $table->unique(['remedial_program_id', 'student_id', 'attempt'], 'remedial_part_prog_stu_att_unique');
            $table->index(['student_id', 'status'], 'remedial_part_stu_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remedial_participants');
        Schema::dropIfExists('remedial_programs');

        Schema::table('units', function (Blueprint $table): void {
            $table->dropColumn('remedial_cap_mode');
        });
    }
};
