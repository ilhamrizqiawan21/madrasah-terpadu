<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 160);
            $table->string('category', 80);
            $table->string('location', 120)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('condition', 20)->default('good');
            $table->date('acquired_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['unit_id', 'code']);
        });

        Schema::create('book_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('books', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->foreignId('book_category_id')->constrained('book_categories')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('title', 180);
            $table->string('author', 120)->nullable();
            $table->string('publisher', 120)->nullable();
            $table->unsignedSmallInteger('publish_year')->nullable();
            $table->string('isbn', 40)->nullable();
            $table->unsignedInteger('stock')->default(1);
            $table->unsignedInteger('available_stock')->default(1);
            $table->timestamps();

            $table->unique(['unit_id', 'code']);
        });

        Schema::create('book_loans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->date('borrowed_on');
            $table->date('due_on');
            $table->date('returned_on')->nullable();
            $table->string('status', 20)->default('borrowed')->index();
            $table->unsignedInteger('fine_amount')->default(0);
            $table->string('notes', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['unit_id', 'status', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_loans');
        Schema::dropIfExists('books');
        Schema::dropIfExists('book_categories');
        Schema::dropIfExists('inventory_assets');
    }
};
