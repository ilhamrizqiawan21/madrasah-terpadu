<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Katalog buku perpustakaan per unit.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $book_category_id
 * @property string $code
 * @property string $title
 * @property string|null $author
 * @property string|null $publisher
 * @property int|null $publish_year
 * @property string|null $isbn
 * @property int $stock
 * @property int $available_stock
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Unit $unit
 * @property-read BookCategory $category
 */
#[Fillable([
    'unit_id',
    'book_category_id',
    'code',
    'title',
    'author',
    'publisher',
    'publish_year',
    'isbn',
    'stock',
    'available_stock',
])]
class Book extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'publish_year' => 'integer',
            'stock' => 'integer',
            'available_stock' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<BookCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BookCategory::class, 'book_category_id');
    }

    /**
     * @return HasMany<BookLoan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(BookLoan::class);
    }
}
