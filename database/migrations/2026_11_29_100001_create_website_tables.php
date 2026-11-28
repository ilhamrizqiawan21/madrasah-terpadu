<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Website Sekolah > Menu Website: menu utama dan sub-menu (satu tingkat) situs publik.
        Schema::create('website_menus', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('website_menus')->cascadeOnDelete();
            $table->string('label', 60);
            $table->string('url', 255);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('open_new_tab')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['parent_id', 'sort_order']);
        });

        // Website Sekolah > Halaman: halaman tersusun dari blok (JSON), bukan HTML bebas.
        Schema::create('website_pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('title', 150);
            $table->string('slug', 120)->unique();
            $table->json('blocks');
            $table->string('meta_description', 300)->nullable();
            $table->string('meta_keywords', 255)->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });

        // Website Sekolah > Agenda.
        Schema::create('website_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('title', 150);
            $table->string('category', 20);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('time_text', 40)->nullable();
            $table->string('location', 150)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_published')->default(true);
            $table->timestamps();
            $table->index(['is_published', 'starts_on']);
        });

        // Website Sekolah > Berita & Artikel. published_at kosong = draf.
        Schema::create('website_posts', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 160)->unique();
            $table->string('category', 20);
            $table->string('cover_path')->nullable();
            $table->text('body');
            $table->string('meta_description', 300)->nullable();
            $table->string('meta_keywords', 255)->nullable();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('published_at')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
            $table->index(['published_at']);
        });

        // Website Sekolah > Galeri: foto (berkas) atau video YouTube.
        Schema::create('website_gallery_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('title', 150);
            $table->string('type', 10);
            $table->string('image_path')->nullable();
            $table->string('video_id', 20)->nullable();
            $table->timestamps();
        });

        // Website Sekolah > Unduhan.
        Schema::create('website_downloads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('title', 150);
            $table->string('category', 20);
            $table->string('file_path');
            $table->string('file_name', 200);
            $table->unsignedInteger('file_size');
            $table->boolean('is_published')->default(true);
            $table->unsignedInteger('download_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_downloads');
        Schema::dropIfExists('website_gallery_items');
        Schema::dropIfExists('website_posts');
        Schema::dropIfExists('website_events');
        Schema::dropIfExists('website_pages');
        Schema::dropIfExists('website_menus');
    }
};
