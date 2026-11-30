<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| PPDB di situs publik (ADR-039): rentang tanggal pendaftaran per gelombang dan asal pendaftar.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->date('opens_on')->nullable()->after('requirements');
            $table->date('closes_on')->nullable()->after('opens_on');
        });

        Schema::table('ppdb_applicants', function (Blueprint $table): void {
            $table->string('source', 10)->default('office')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_applicants', function (Blueprint $table): void {
            $table->dropColumn('source');
        });

        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->dropColumn(['opens_on', 'closes_on']);
        });
    }
};
