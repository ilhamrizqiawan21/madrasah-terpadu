<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->foreignId('student_id')->nullable()->change();
            $table->foreignId('guardian_id')->nullable()->change();
            $table->foreignId('ppdb_applicant_id')
                ->nullable()
                ->after('guardian_id')
                ->constrained('ppdb_applicants')
                ->restrictOnDelete();

            $table->index(['ppdb_applicant_id', 'status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->dropIndex(['ppdb_applicant_id', 'status', 'expires_at']);
            $table->dropConstrainedForeignId('ppdb_applicant_id');
            $table->foreignId('student_id')->nullable(false)->change();
            $table->foreignId('guardian_id')->nullable(false)->change();
        });
    }
};
