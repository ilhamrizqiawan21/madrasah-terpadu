<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biometric_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->string('device_name', 80);
            $table->string('device_pin', 40);
            $table->string('person_name', 120);
            $table->string('person_type', 20)->default('staff');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->dateTime('scanned_at');
            $table->string('direction', 10)->default('in');
            $table->string('verify_mode', 20)->default('fingerprint');
            $table->string('sync_status', 20)->default('recorded');
            $table->text('raw_payload')->nullable();
            $table->timestamps();

            $table->index(['unit_id', 'scanned_at']);
            $table->index(['device_name', 'scanned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biometric_logs');
    }
};
