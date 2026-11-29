<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookCategory;
use App\Models\Unit;
use App\Models\User;
use App\Services\Facilities\LibraryService;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Fasilitas > Katalog Buku Perpustakaan.
 */
class BookController extends Controller
{
    public function __construct(private readonly LibraryService $service) {}

    public function index(Request $request): Response|SymfonyResponse
    {
        $unitId = $request->integer('unit') ?: null;
        $categoryId = $request->integer('category') ?: null;
        $search = trim($request->string('search')->toString());

        $paginatorQuery = Book::query()
            ->with(['unit:id,code', 'category:id,name'])
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when($categoryId !== null, fn (Builder $q) => $q->where('book_category_id', $categoryId))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%")
                        ->orWhere('author', 'like', "%{$search}%")
                        ->orWhere('isbn', 'like', "%{$search}%");
                });
            })
            ->orderBy('title')
            ->orderBy('id');

        $export = TableExport::respond(
            $request,
            'Katalog Buku Perpustakaan',
            'Per '.now('Asia/Makassar')->translatedFormat('j F Y'),
            ['No', 'Unit', 'Kode', 'Judul', 'Kategori', 'Penulis', 'Penerbit', 'Tahun', 'ISBN', 'Stok', 'Tersedia'],
            fn (): array => TableExport::numbered((clone $paginatorQuery)->get()->map(fn (Book $b): array => [
                $b->unit->code, $b->code, $b->title, $b->category->name, $b->author, $b->publisher, $b->publish_year, $b->isbn, $b->stock, $b->available_stock,
            ])),
        );
        if ($export !== null) {
            return $export;
        }

        $paginator = (clone $paginatorQuery)
            ->paginate(25)
            ->withQueryString();

        $rows = array_values(array_map(fn (Book $b): array => [
            'id' => $b->id,
            'unit_id' => $b->unit_id,
            'unit_name' => $b->unit->code,
            'book_category_id' => $b->book_category_id,
            'category_name' => $b->category->name,
            'code' => $b->code,
            'title' => $b->title,
            'author' => $b->author ?? '',
            'publisher' => $b->publisher ?? '',
            'publish_year' => $b->publish_year,
            'isbn' => $b->isbn ?? '',
            'stock' => $b->stock,
            'available_stock' => $b->available_stock,
        ], $paginator->items()));

        $units = array_values(Unit::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => "{$u->code} — {$u->name}"])
            ->all());

        $categories = array_values(BookCategory::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (BookCategory $c): array => ['value' => (string) $c->id, 'label' => $c->name])
            ->all());

        return Inertia::render('admin/facilities/books', [
            'books' => [
                'data' => $rows,
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
            ],
            'filters' => [
                'search' => $search,
                'unit' => $unitId,
                'category' => $categoryId,
            ],
            'unitOptions' => $units,
            'categoryOptions' => $categories,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->service->createBook($this->validated($request), $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Buku ditambahkan ke katalog.']);

        return back();
    }

    public function update(Request $request, Book $book): RedirectResponse
    {
        $this->service->updateBook($book, $this->validated($request), $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data buku diperbarui.']);

        return back();
    }

    public function destroy(Request $request, Book $book): RedirectResponse
    {
        $this->service->deleteBook($book, $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Buku dihapus dari katalog.']);

        return back();
    }

    /**
     * @return array{
     *     unit_id: int,
     *     book_category_id: int,
     *     code: string,
     *     title: string,
     *     author?: string|null,
     *     publisher?: string|null,
     *     publish_year?: int|null,
     *     isbn?: string|null,
     *     stock: int,
     * }
     */
    private function validated(Request $request): array
    {
        /** @var array{unit_id: int, book_category_id: int, code: string, title: string, author?: string|null, publisher?: string|null, publish_year?: int|null, isbn?: string|null, stock: int} */
        return $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'book_category_id' => ['required', 'integer', 'exists:book_categories,id'],
            'code' => ['required', 'string', 'max:40'],
            'title' => ['required', 'string', 'max:180'],
            'author' => ['nullable', 'string', 'max:120'],
            'publisher' => ['nullable', 'string', 'max:120'],
            'publish_year' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'isbn' => ['nullable', 'string', 'max:40'],
            'stock' => ['required', 'integer', 'min:1', 'max:10000'],
        ], [], [
            'unit_id' => 'unit',
            'book_category_id' => 'kategori buku',
            'code' => 'kode buku',
            'title' => 'judul buku',
            'author' => 'pengarang',
            'publisher' => 'penerbit',
            'publish_year' => 'tahun terbit',
            'isbn' => 'ISBN',
            'stock' => 'stok total',
        ]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
