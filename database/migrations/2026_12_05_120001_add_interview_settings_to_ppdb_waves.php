<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table): void {
            // Null berarti memakai bawaan `config/ppdb.php`.
            $table->json('interview_hours')->nullable();
            $table->unsignedSmallInteger('interview_capacity')->nullable();
            $table->unsignedTinyInteger('interview_window_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->dropColumn(['interview_hours', 'interview_capacity', 'interview_window_days']);
        });
    }
};
