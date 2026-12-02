<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memorization_materials', function (Blueprint $table): void {
            $table->text('latin_text')->nullable()->after('arabic_text');
            $table->string('category', 80)->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('memorization_materials', function (Blueprint $table): void {
            $table->dropColumn(['latin_text', 'category']);
        });
    }
};
