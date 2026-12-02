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
        Schema::table('point_rules', function (Blueprint $table): void {
            $table->string('severity', 10)->nullable()->default('ringan')->after('level')->index();
        });

        DB::table('point_rules')
            ->where('category', '!=', 'violation')
            ->update(['severity' => null]);
    }

    public function down(): void
    {
        Schema::table('point_rules', function (Blueprint $table): void {
            $table->dropIndex(['severity']);
            $table->dropColumn('severity');
        });
    }
};
