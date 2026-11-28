<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-030 §7: slip gaji per pegawai per bulan. Komponen disimpan apa adanya (bukan dihitung ulang)
        // agar slip lama tidak berubah saat data pegawai diubah. Pembayaran = entri keluar di cash_entries.
        Schema::create('payroll_slips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('staff_profile_id')->constrained('staff_profiles')->restrictOnDelete();
            $table->date('period');
            $table->unsignedBigInteger('base_salary')->default(0);
            $table->unsignedBigInteger('allowance')->default(0);
            $table->unsignedSmallInteger('teaching_hours')->default(0);
            $table->unsignedBigInteger('hourly_rate')->default(0);
            $table->unsignedBigInteger('bonus')->default(0);
            $table->unsignedBigInteger('attendance_deduction')->default(0);
            $table->unsignedBigInteger('loan_deduction')->default(0);
            $table->unsignedBigInteger('other_deduction')->default(0);
            $table->string('notes', 255)->nullable();
            $table->string('status', 10);
            $table->date('paid_date')->nullable();
            $table->string('cash_box', 4)->nullable();
            $table->foreignId('cash_entry_id')->nullable()->constrained('cash_entries')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['unit_id', 'period', 'status']);
            $table->index(['staff_profile_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_slips');
    }
};
