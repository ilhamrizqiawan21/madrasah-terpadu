<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_book_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->date('visit_date');
            $table->string('visitor_name', 120);
            $table->string('institution', 120)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('purpose', 255);
            $table->string('meet_with', 120)->nullable();
            $table->string('arrived_at', 5);
            $table->string('left_at', 5)->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['unit_id', 'visit_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_book_entries');
    }
};
