<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->unsignedBigInteger('entrance_fee')->nullable();
            $table->dateTime('entrance_fee_due_at')->nullable();
        });
        Schema::create('ppdb_entrance_bills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ppdb_applicant_id')->unique()->constrained('ppdb_applicants')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->dateTime('issued_at');
            $table->dateTime('due_at');
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
            $table->index(['paid_at', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppdb_entrance_bills');
        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->dropColumn(['entrance_fee', 'entrance_fee_due_at']);
        });
    }
};
