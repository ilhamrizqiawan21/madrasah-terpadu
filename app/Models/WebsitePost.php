<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Berita, prestasi, atau pengumuman. Isi ditulis dalam Markdown sederhana (HTML mentah dibuang
 * saat ditampilkan). `published_at` kosong = draf; tanggal mendatang = terjadwal.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string $category
 * @property string|null $cover_path
 * @property string $body
 * @property string|null $meta_description
 * @property string|null $meta_keywords
 * @property int $author_id
 * @property CarbonImmutable|null $published_at
 * @property int $views
 * @property-read User $author
 */
#[Fillable(['title', 'slug', 'category', 'cover_path', 'body', 'meta_description', 'meta_keywords', 'author_id', 'published_at', 'views'])]
class WebsitePost extends Model
{
    /** @var array<string, string> */
    public const CATEGORIES = [
        'news' => 'Berita sekolah',
        'achievement' => 'Prestasi siswa',
        'announcement' => 'Pengumuman',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['published_at' => 'immutable_datetime', 'views' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @param  Builder<WebsitePost>  $query
     * @return Builder<WebsitePost>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }
}
