<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Halaman situs publik yang disusun dari blok. Slug `beranda` mengisi bagian atas halaman depan.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $title
 * @property string $slug
 * @property list<array<string, mixed>> $blocks
 * @property string|null $meta_description
 * @property string|null $meta_keywords
 * @property bool $is_published
 * @property-read Unit|null $unit
 */
#[Fillable(['unit_id', 'title', 'slug', 'blocks', 'meta_description', 'meta_keywords', 'is_published'])]
class WebsitePage extends Model
{
    public const HOME_SLUG = 'beranda';

    /** Slug yang dipakai rute situs sendiri, jadi tidak boleh dipakai halaman. */
    public const RESERVED_SLUGS = ['berita', 'agenda', 'galeri', 'unduhan', 'login', 'masuk', 'admin', 'wali', 'dashboard', 'sitemap', 'storage', 'build', 'kantin', 'gerbang', 'ujian', 'aplikasi'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['blocks' => 'array', 'is_published' => 'boolean'];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
