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
            $table->foreignId('spp_fee_type_id')->nullable()->constrained('fee_types')->restrictOnDelete();
        });

        Schema::table('ppdb_entrance_bills', function (Blueprint $table): void {
            $table->unsignedBigInteger('entrance_amount')->nullable();
            $table->foreignId('spp_fee_type_id')->nullable()->constrained('fee_types')->restrictOnDelete();
            $table->unsignedBigInteger('spp_amount')->default(0);
            $table->date('spp_period')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_entrance_bills', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('spp_fee_type_id');
            $table->dropColumn(['entrance_amount', 'spp_amount', 'spp_period']);
        });

        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('spp_fee_type_id');
        });
    }
};
