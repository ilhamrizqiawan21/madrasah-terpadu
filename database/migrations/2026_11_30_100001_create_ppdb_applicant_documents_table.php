<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Berkas persyaratan yang diunggah calon siswa dari formulir PPDB online (ADR-040). Disimpan di disk privat.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppdb_applicant_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ppdb_applicant_id')->constrained()->cascadeOnDelete();
            $table->string('original_name', 150);
            $table->string('path');
            $table->string('mime_type', 100);
            $table->unsignedInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppdb_applicant_documents');
    }
};
