<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_vehicles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('plate_number', 25);
            $table->string('name', 100);
            $table->string('driver_name', 120);
            $table->string('driver_phone', 30)->nullable();
            $table->unsignedSmallInteger('capacity')->default(12);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['unit_id', 'code']);
        });

        Schema::create('transport_routes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('transport_vehicles')->nullOnDelete();
            $table->string('name', 120);
            $table->string('pickup_area', 160);
            $table->string('departure_time', 5);
            $table->string('return_time', 5)->nullable();
            $table->unsignedInteger('monthly_fee')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('transport_route_students', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('route_id')->constrained('transport_routes')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('pickup_point', 160)->nullable();
            $table->timestamps();

            $table->unique(['route_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_route_students');
        Schema::dropIfExists('transport_routes');
        Schema::dropIfExists('transport_vehicles');
    }
};
