<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_applicant_documents', function (Blueprint $table): void {
            // Nama persyaratan yang dipenuhi berkas ini (baris dari ppdb_waves.requirements saat unggah).
            $table->string('requirement', 100)->nullable()->after('ppdb_applicant_id');
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_applicant_documents', function (Blueprint $table): void {
            $table->dropColumn('requirement');
        });
    }
};
