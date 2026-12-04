<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remedial_participants', function (Blueprint $table): void {
            $table->boolean('mastery_override')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('remedial_participants', function (Blueprint $table): void {
            $table->dropColumn('mastery_override');
        });
    }
};
