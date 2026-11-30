<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // U-16 / T-1701: jenis slot + jam khusus hari tertentu (null = berlaku tiap hari sekolah).
        Schema::table('lesson_periods', function (Blueprint $table): void {
            $table->string('kind', 12)->default('lesson')->after('ends_at');
            $table->unsignedTinyInteger('weekday')->nullable()->after('unit_id');
        });

        DB::table('lesson_periods')->where('is_break', true)->update(['kind' => 'break']);

        Schema::table('lesson_periods', function (Blueprint $table): void {
            $table->dropUnique(['unit_id', 'name']);
            $table->unique(['unit_id', 'weekday', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('lesson_periods', function (Blueprint $table): void {
            $table->dropUnique(['unit_id', 'weekday', 'name']);
            $table->unique(['unit_id', 'name']);
        });

        Schema::table('lesson_periods', function (Blueprint $table): void {
            $table->dropColumn(['kind', 'weekday']);
        });
    }
};
