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
            $table->unsignedBigInteger('entrance_fee_male')->nullable();
            $table->unsignedBigInteger('entrance_fee_female')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->dropColumn(['entrance_fee_male', 'entrance_fee_female']);
        });
    }
};
