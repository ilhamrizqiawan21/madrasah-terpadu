<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-030 §5: Dana BOS per termin → RKAS (pagu kegiatan) → belanja (BKU BOS / SPJ).
        // Uangnya sendiri tetap di cash_entries; tabel ini menyimpan struktur anggaran dan tautannya.
        Schema::create('bos_tranches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->string('name', 60);
            $table->date('received_date');
            $table->unsignedBigInteger('amount');
            $table->string('cash_box', 4);
            $table->string('reference_no', 50)->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('cash_entry_id')->constrained('cash_entries')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['unit_id', 'fiscal_year']);
        });

        Schema::create('bos_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bos_tranche_id')->constrained('bos_tranches')->restrictOnDelete();
            $table->string('code', 30)->nullable();
            $table->string('name', 150);
            $table->unsignedBigInteger('budget');
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $table->unique(['bos_tranche_id', 'name']);
        });

        Schema::create('bos_expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bos_activity_id')->constrained('bos_activities')->restrictOnDelete();
            $table->date('spent_date');
            $table->unsignedBigInteger('amount');
            $table->string('cash_box', 4);
            $table->string('reference_no', 50)->nullable();
            $table->string('vendor', 120)->nullable();
            $table->string('description', 255);
            $table->foreignId('cash_entry_id')->constrained('cash_entries')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['bos_activity_id', 'cancelled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bos_expenses');
        Schema::dropIfExists('bos_activities');
        Schema::dropIfExists('bos_tranches');
    }
};
