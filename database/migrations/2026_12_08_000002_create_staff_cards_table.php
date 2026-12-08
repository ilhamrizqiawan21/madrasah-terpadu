<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-071 butir 2: kartu RFID khusus pegawai, terpisah dari kartu siswa.
 * UID hanya unik di antara kartu aktif lewat kolom virtual `active_token_hash`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('token_hash', 64);
            $table->string('active_token_hash', 64)
                ->virtualAs('CASE WHEN revoked_at IS NULL THEN token_hash ELSE NULL END')
                ->nullable();
            $table->timestamp('issued_at');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('token_hash', 'staff_cards_token_hash_idx');
            $table->unique('active_token_hash', 'staff_cards_active_token_hash_unique');
            $table->index(['user_id', 'revoked_at'], 'staff_cards_user_revoked_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_cards');
    }
};
