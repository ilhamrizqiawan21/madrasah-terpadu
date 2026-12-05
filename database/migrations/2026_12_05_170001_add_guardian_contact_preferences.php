<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('guardian_whatsapp_allowed')->default(false));
        Schema::table('units', fn (Blueprint $table) => $table->string('school_phone', 25)->nullable());
        Schema::table('extracurriculars', fn (Blueprint $table) => $table->string('schedule', 160)->nullable());
    }

    public function down(): void
    {
        Schema::table('extracurriculars', fn (Blueprint $table) => $table->dropColumn('schedule'));
        Schema::table('units', fn (Blueprint $table) => $table->dropColumn('school_phone'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('guardian_whatsapp_allowed'));
    }
};
