<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppdb_wave_requirements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ppdb_wave_id')->constrained('ppdb_waves')->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->string('key', 64);
            $table->string('label', 120);
            $table->string('type', 16);
            $table->boolean('is_required')->default(true);
            $table->unsignedSmallInteger('position')->default(1);
            $table->string('help_text', 255)->nullable();
            $table->timestamps();

            $table->unique(['ppdb_wave_id', 'version', 'key'], 'ppdb_wave_req_ver_key_unique');
            $table->index(['ppdb_wave_id', 'version', 'position'], 'ppdb_wave_req_ver_pos_idx');
        });

        Schema::create('ppdb_applicant_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ppdb_applicant_id')->constrained('ppdb_applicants')->cascadeOnDelete();
            $table->string('requirement_key', 64);
            $table->unsignedInteger('requirement_version')->default(1);
            $table->text('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['ppdb_applicant_id', 'requirement_key'], 'ppdb_applicant_ans_key_unique');
        });

        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->unsignedInteger('requirement_version')->default(1)->after('requirements');
        });

        Schema::table('ppdb_applicants', function (Blueprint $table): void {
            $table->unsignedInteger('requirement_version')->nullable()->after('reregistered_at');
        });

        Schema::table('ppdb_applicant_documents', function (Blueprint $table): void {
            $table->string('requirement_key', 64)->nullable()->after('requirement');
            $table->index(['ppdb_applicant_id', 'requirement_key'], 'ppdb_applicant_docs_req_key_idx');
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_applicant_documents', function (Blueprint $table): void {
            $table->dropIndex('ppdb_applicant_docs_req_key_idx');
            $table->dropColumn('requirement_key');
        });

        Schema::table('ppdb_applicants', function (Blueprint $table): void {
            $table->dropColumn('requirement_version');
        });

        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->dropColumn('requirement_version');
        });

        Schema::dropIfExists('ppdb_applicant_answers');
        Schema::dropIfExists('ppdb_wave_requirements');
    }
};
