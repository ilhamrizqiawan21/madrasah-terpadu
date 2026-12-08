<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-071 butir 1: UID/token hanya unik di antara kartu AKTIF, sehingga kartu yang
 * sudah dicabut bisa didaftarkan ulang tanpa menghapus riwayatnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_cards', function (Blueprint $table): void {
            $table->index('token_hash', 'student_cards_token_hash_idx');
            $table->dropUnique('student_cards_token_hash_unique');
            $table->string('active_token_hash', 64)
                ->virtualAs('CASE WHEN revoked_at IS NULL THEN token_hash ELSE NULL END')
                ->nullable();
            $table->unique('active_token_hash', 'student_cards_active_token_hash_unique');
        });
    }

    public function down(): void
    {
        Schema::table('student_cards', function (Blueprint $table): void {
            $table->dropUnique('student_cards_active_token_hash_unique');
            $table->dropColumn('active_token_hash');
            $table->unique('token_hash', 'student_cards_token_hash_unique');
            $table->dropIndex('student_cards_token_hash_idx');
        });
    }
};
