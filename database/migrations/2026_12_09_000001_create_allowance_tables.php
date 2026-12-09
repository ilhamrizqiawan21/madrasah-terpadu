<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-073: master jenis tunjangan, penugasan berriwayat per pegawai, dan salinan rincian di slip.
        Schema::create('allowance_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->string('name', 80);
            $table->unsignedBigInteger('default_amount')->default(0);
            $table->string('source', 10)->default('manual');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('staff_allowances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('allowance_type_id')->constrained('allowance_types')->restrictOnDelete();
            $table->foreignId('staff_profile_id')->constrained('staff_profiles')->restrictOnDelete();
            $table->unsignedBigInteger('amount')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['staff_profile_id', 'starts_on']);
        });

        Schema::create('payroll_slip_allowances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_slip_id')->constrained('payroll_slips')->cascadeOnDelete();
            $table->foreignId('allowance_type_id')->nullable()->constrained('allowance_types')->nullOnDelete();
            $table->string('name', 80);
            $table->unsignedBigInteger('amount');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_slip_allowances');
        Schema::dropIfExists('staff_allowances');
        Schema::dropIfExists('allowance_types');
    }
};
