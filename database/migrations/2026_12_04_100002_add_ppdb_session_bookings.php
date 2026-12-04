<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_selection_sessions', function (Blueprint $table): void {
            $table->unsignedInteger('capacity')->nullable();
        });
        Schema::table('ppdb_applicants', function (Blueprint $table): void {
            $table->foreignId('selection_session_id')->nullable()->constrained('ppdb_selection_sessions')->restrictOnDelete();
            $table->dateTime('selection_booked_at')->nullable();
            $table->string('selection_attendance', 20)->default('scheduled');
            $table->dateTime('selection_attended_at')->nullable();
            $table->dateTime('disqualified_at')->nullable();
            $table->string('disqualification_reason')->nullable();
            $table->index(['ppdb_wave_id', 'disqualified_at', 'selection_session_id'], 'ppdb_unbooked_index');
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_applicants', function (Blueprint $table): void {
            $table->dropIndex('ppdb_unbooked_index');
            $table->dropConstrainedForeignId('selection_session_id');
            $table->dropColumn(['selection_booked_at', 'selection_attendance', 'selection_attended_at', 'disqualified_at', 'disqualification_reason']);
        });
        Schema::table('ppdb_selection_sessions', function (Blueprint $table): void {
            $table->dropColumn('capacity');
        });
    }
};
