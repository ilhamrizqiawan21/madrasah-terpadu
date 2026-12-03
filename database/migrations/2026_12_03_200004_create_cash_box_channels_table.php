<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_box_channels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->string('channel', 50);
            $table->foreignId('cash_box_id')->constrained('cash_boxes')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['unit_id', 'channel']);
            $table->index(['unit_id', 'cash_box_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_box_channels');
    }
};
