<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookCategory;
use App\Models\User;
use App\Services\Facilities\LibraryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fasilitas > Kategori Buku Perpustakaan.
 */
class BookCategoryController extends Controller
{
    public function __construct(private readonly LibraryService $service) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());

        $paginator = BookCategory::query()
            ->withCount('books')
            ->when($search !== '', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $rows = array_values(array_map(fn (BookCategory $c): array => [
            'id' => $c->id,
            'name' => $c->name,
            'description' => $c->description ?? '',
            'books_count' => $c->books_count,
        ], $paginator->items()));

        return Inertia::render('admin/facilities/book-categories', [
            'categories' => [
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
            'filters' => ['search' => $search],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('book_categories', 'name')],
            'description' => ['nullable', 'string', 'max:255'],
        ], [], ['name' => 'nama kategori', 'description' => 'keterangan']);

        /** @var array{name: string, description?: string|null} $validated */
        $this->service->createCategory($validated, $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategori buku ditambahkan.']);

        return back();
    }

    public function update(Request $request, BookCategory $category): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('book_categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:255'],
        ], [], ['name' => 'nama kategori', 'description' => 'keterangan']);

        /** @var array{name: string, description?: string|null} $validated */
        $this->service->updateCategory($category, $validated, $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategori buku diperbarui.']);

        return back();
    }

    public function destroy(Request $request, BookCategory $category): RedirectResponse
    {
        $this->service->deleteCategory($category, $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategori buku dihapus.']);

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
