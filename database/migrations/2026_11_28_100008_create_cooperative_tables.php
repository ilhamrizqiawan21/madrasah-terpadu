<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fasilitas > Produk Koperasi: barang koperasi, seragam per ukuran, dan ATK.
        Schema::create('cooperative_products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('product_category_id')->constrained('product_categories')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('size', 30);
            $table->unsignedInteger('price');
            $table->unsignedInteger('stock');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['unit_id', 'name', 'size']);
            $table->index(['unit_id', 'is_active']);
        });

        // Fasilitas > Penjualan Koperasi: satu baris per pengambilan barang oleh siswa. Nama, ukuran,
        // dan harga disalin agar riwayat tetap benar walau barang diubah atau dihapus.
        Schema::create('cooperative_sales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('cooperative_product_id')->nullable()->constrained('cooperative_products')->nullOnDelete();
            $table->string('product_name', 100);
            $table->string('product_size', 30);
            $table->unsignedInteger('unit_price');
            $table->unsignedSmallInteger('qty');
            $table->unsignedInteger('total');
            $table->string('payment_method', 10);
            $table->foreignId('wallet_entry_id')->nullable()->constrained('wallet_entries')->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->restrictOnDelete();
            $table->foreignId('sold_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('sold_at');
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();
            $table->index(['unit_id', 'sold_at']);
            $table->index(['student_id', 'sold_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cooperative_sales');
        Schema::dropIfExists('cooperative_products');
    }
};
