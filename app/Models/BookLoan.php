<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Sirkulasi peminjaman dan pengembalian buku perpustakaan.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $book_id
 * @property int $student_id
 * @property CarbonImmutable $borrowed_on
 * @property CarbonImmutable $due_on
 * @property CarbonImmutable|null $returned_on
 * @property string $status
 * @property int $fine_amount
 * @property string|null $notes
 * @property int|null $recorded_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Unit $unit
 * @property-read Book $book
 * @property-read Student $student
 */
#[Fillable([
    'unit_id',
    'book_id',
    'student_id',
    'borrowed_on',
    'due_on',
    'returned_on',
    'status',
    'fine_amount',
    'notes',
    'recorded_by',
])]
class BookLoan extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'borrowed_on' => 'immutable_date',
            'due_on' => 'immutable_date',
            'returned_on' => 'immutable_date',
            'fine_amount' => 'integer',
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
     * @return BelongsTo<Book, $this>
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
