<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-030 §6: ZIS dana amanah. Penerimaan (muzakki/donatur) dan penyaluran (mustahik) per kategori.
        // Uangnya di cash_entries; saldo per kategori = saldo pos sistem zis_<kategori>.
        Schema::create('zis_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->string('kind', 12);
            $table->string('category', 20);
            $table->date('transaction_date');
            $table->unsignedBigInteger('amount');
            $table->string('cash_box', 4);
            $table->string('party_type', 20);
            $table->string('party_name', 120);
            $table->string('reference_no', 50)->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('cash_entry_id')->constrained('cash_entries')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['unit_id', 'transaction_date']);
            $table->index(['unit_id', 'category', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zis_transactions');
    }
};
