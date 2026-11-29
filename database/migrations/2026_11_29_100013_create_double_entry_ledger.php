<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-037: pembukuan berpasangan (debit/kredit) sebagai lapisan di atas Buku Kas Umum.
        // Transaksi kas diturunkan ke jurnal saat laporan dibuat; tabel di bawah hanya menyimpan
        // bagan akun, pemetaan pos kas → akun, dan jurnal manual (penyesuaian, saldo awal).
        Schema::create('ledger_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->string('code', 20);
            $table->string('name', 100);
            $table->string('type', 12);
            $table->string('system_key', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['unit_id', 'code']);
            $table->unique(['unit_id', 'system_key']);
        });

        Schema::create('ledger_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('cash_account_id')->constrained('cash_accounts')->cascadeOnDelete();
            $table->foreignId('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->timestamps();
            $table->unique('cash_account_id');
        });

        Schema::create('journals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->date('entry_date');
            $table->string('number', 30)->nullable()->unique();
            $table->string('description', 255);
            $table->foreignId('reverses_journal_id')->nullable()->constrained('journals')->restrictOnDelete();
            $table->string('reversal_reason', 255)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['unit_id', 'entry_date']);
        });

        Schema::create('journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);
            $table->string('memo', 150)->nullable();
            $table->index('ledger_account_id');
        });
    }
};
