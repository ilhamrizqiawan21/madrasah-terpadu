<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_applicants', function (Blueprint $table): void {
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('delete_reason')->nullable();
            $table->index('deleted_at', 'ppdb_applicants_deleted_at_idx');
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_applicants', function (Blueprint $table): void {
            $table->dropIndex('ppdb_applicants_deleted_at_idx');
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropColumn('delete_reason');
            $table->dropSoftDeletes();
        });
    }
};
