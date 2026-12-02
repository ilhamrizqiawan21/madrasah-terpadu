<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Akun masuk siswa (ADR-047): dibuat saat pendaftaran PPDB online, lalu ditautkan ke data siswa saat konversi.
 * Satu akun untuk satu pendaftar/siswa; akun dihapus tidak menghapus datanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_applicants', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->unique()->after('student_id')->constrained('users')->nullOnDelete();
        });

        Schema::table('students', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->unique()->after('unit_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('user_id');
        });

        Schema::table('ppdb_applicants', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
