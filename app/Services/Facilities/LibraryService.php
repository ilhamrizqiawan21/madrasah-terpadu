<?php

declare(strict_types=1);

namespace App\Services\Facilities;

use App\Models\Book;
use App\Models\BookCategory;
use App\Models\BookLoan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Penulis tunggal kategori buku, katalog buku, dan sirkulasi peminjaman perpustakaan.
 */
final class LibraryService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{name: string, description?: string|null}  $data
     */
    public function createCategory(array $data, User $actor): BookCategory
    {
        return DB::transaction(function () use ($data, $actor): BookCategory {
            $category = BookCategory::query()->create([
                'name' => trim($data['name']),
                'description' => isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null,
            ]);

            $this->auditLogger->record('created', $category, after: ['name' => $category->name], userId: $actor->id);

            return $category;
        });
    }

    /**
     * @param  array{name: string, description?: string|null}  $data
     */
    public function updateCategory(BookCategory $category, array $data, User $actor): BookCategory
    {
        return DB::transaction(function () use ($category, $data, $actor): BookCategory {
            $before = ['name' => $category->name];
            $category->forceFill([
                'name' => trim($data['name']),
                'description' => isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null,
            ])->save();

            $this->auditLogger->record('updated', $category, before: $before, after: ['name' => $category->name], userId: $actor->id);

            return $category;
        });
    }

    public function deleteCategory(BookCategory $category, User $actor): void
    {
        DB::transaction(function () use ($category, $actor): void {
            if ($category->books()->exists()) {
                throw ValidationException::withMessages(['category' => 'Kategori masih memiliki koleksi buku.']);
            }

            $this->auditLogger->record('deleted', $category, before: ['name' => $category->name], userId: $actor->id);
            $category->delete();
        });
    }

    /**
     * @param  array{
     *     unit_id: int,
     *     book_category_id: int,
     *     code: string,
     *     title: string,
     *     author?: string|null,
     *     publisher?: string|null,
     *     publish_year?: int|null,
     *     isbn?: string|null,
     *     stock: int,
     * }  $data
     */
    public function createBook(array $data, User $actor): Book
    {
        return DB::transaction(function () use ($data, $actor): Book {
            $code = Str::upper(trim($data['code']));
            if (Book::query()->where('unit_id', $data['unit_id'])->where('code', $code)->exists()) {
                throw ValidationException::withMessages(['code' => 'Kode buku sudah digunakan di unit ini.']);
            }

            $book = Book::query()->create([
                'unit_id' => $data['unit_id'],
                'book_category_id' => $data['book_category_id'],
                'code' => $code,
                'title' => trim($data['title']),
                'author' => isset($data['author']) && trim($data['author']) !== '' ? trim($data['author']) : null,
                'publisher' => isset($data['publisher']) && trim($data['publisher']) !== '' ? trim($data['publisher']) : null,
                'publish_year' => $data['publish_year'] ?? null,
                'isbn' => isset($data['isbn']) && trim($data['isbn']) !== '' ? trim($data['isbn']) : null,
                'stock' => $data['stock'],
                'available_stock' => $data['stock'],
            ]);

            $this->auditLogger->record('created', $book, after: ['code' => $book->code, 'title' => $book->title], userId: $actor->id);

            return $book;
        });
    }

    /**
     * @param  array{
     *     unit_id: int,
     *     book_category_id: int,
     *     code: string,
     *     title: string,
     *     author?: string|null,
     *     publisher?: string|null,
     *     publish_year?: int|null,
     *     isbn?: string|null,
     *     stock: int,
     * }  $data
     */
    public function updateBook(Book $book, array $data, User $actor): Book
    {
        return DB::transaction(function () use ($book, $data, $actor): Book {
            $locked = Book::query()->whereKey($book->id)->lockForUpdate()->firstOrFail();
            $code = Str::upper(trim($data['code']));

            if (Book::query()->where('unit_id', $data['unit_id'])->where('code', $code)->whereKeyNot($locked->id)->exists()) {
                throw ValidationException::withMessages(['code' => 'Kode buku sudah digunakan di unit ini.']);
            }

            $borrowedCount = max(0, $locked->stock - $locked->available_stock);
            if ($data['stock'] < $borrowedCount) {
                throw ValidationException::withMessages([
                    'stock' => "Stok tidak boleh kurang dari jumlah yang sedang dipinjam ({$borrowedCount}).",
                ]);
            }

            $locked->forceFill([
                'unit_id' => $data['unit_id'],
                'book_category_id' => $data['book_category_id'],
                'code' => $code,
                'title' => trim($data['title']),
                'author' => isset($data['author']) && trim($data['author']) !== '' ? trim($data['author']) : null,
                'publisher' => isset($data['publisher']) && trim($data['publisher']) !== '' ? trim($data['publisher']) : null,
                'publish_year' => $data['publish_year'] ?? null,
                'isbn' => isset($data['isbn']) && trim($data['isbn']) !== '' ? trim($data['isbn']) : null,
                'stock' => $data['stock'],
                'available_stock' => $data['stock'] - $borrowedCount,
            ])->save();

            $this->auditLogger->record('updated', $locked, after: ['code' => $locked->code, 'title' => $locked->title], userId: $actor->id);

            return $locked;
        });
    }

    public function deleteBook(Book $book, User $actor): void
    {
        DB::transaction(function () use ($book, $actor): void {
            if ($book->loans()->where('status', 'borrowed')->exists()) {
                throw ValidationException::withMessages(['book' => 'Buku masih ada yang sedang dipinjam.']);
            }

            $this->auditLogger->record('deleted', $book, before: ['code' => $book->code, 'title' => $book->title], userId: $actor->id);
            $book->delete();
        });
    }

    /**
     * @param  array{book_id: int, student_id: int, borrowed_on: string, due_on: string, notes?: string|null}  $data
     */
    public function borrow(array $data, User $actor): BookLoan
    {
        return DB::transaction(function () use ($data, $actor): BookLoan {
            $book = Book::query()->whereKey($data['book_id'])->lockForUpdate()->firstOrFail();

            if ($book->available_stock < 1) {
                throw ValidationException::withMessages([
                    'book_id' => 'Stok buku tersedia sedang kosong.',
                ]);
            }

            $book->decrement('available_stock');

            $loan = BookLoan::query()->create([
                'unit_id' => $book->unit_id,
                'book_id' => $book->id,
                'student_id' => $data['student_id'],
                'borrowed_on' => $data['borrowed_on'],
                'due_on' => $data['due_on'],
                'status' => 'borrowed',
                'fine_amount' => 0,
                'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
                'recorded_by' => $actor->id,
            ]);

            $this->auditLogger->record('created', $loan, after: ['book_id' => $book->id, 'student_id' => $loan->student_id], userId: $actor->id);

            return $loan;
        });
    }

    public function returnBook(BookLoan $loan, string $returnedOn, int $fineAmount, User $actor): BookLoan
    {
        return DB::transaction(function () use ($loan, $returnedOn, $fineAmount, $actor): BookLoan {
            $locked = BookLoan::query()->whereKey($loan->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'borrowed') {
                throw ValidationException::withMessages([
                    'status' => 'Peminjaman ini sudah dikembalikan.',
                ]);
            }

            $book = Book::query()->whereKey($locked->book_id)->lockForUpdate()->firstOrFail();
            $book->increment('available_stock');

            $locked->forceFill([
                'status' => 'returned',
                'returned_on' => $returnedOn,
                'fine_amount' => $fineAmount,
            ])->save();

            $this->auditLogger->record('returned', $locked, before: ['status' => 'borrowed'], after: ['status' => 'returned', 'fine_amount' => $fineAmount], userId: $actor->id);

            return $locked;
        });
    }
}
