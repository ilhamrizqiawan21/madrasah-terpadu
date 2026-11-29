<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-038: token QR disimpan juga terenkripsi (APP_KEY) agar cetak ulang memakai QR yang sama.
        // Pencarian scan tetap lewat token_hash; kolom ini hanya dibaca saat mencetak kartu.
        Schema::table('student_cards', function (Blueprint $table): void {
            $table->text('token_encrypted')->nullable()->after('token_hash');
            $table->index(['student_id', 'kind', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::table('student_cards', function (Blueprint $table): void {
            $table->dropIndex(['student_id', 'kind', 'revoked_at']);
            $table->dropColumn('token_encrypted');
        });
    }
};
