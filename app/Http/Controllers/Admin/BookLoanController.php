<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookLoan;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Facilities\LibraryService;
use App\Support\AppTimezone;
use App\Support\Money;
use App\Support\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Fasilitas > Peminjaman Buku Perpustakaan.
 */
class BookLoanController extends Controller
{
    public function __construct(private readonly LibraryService $service) {}

    public function index(Request $request): Response|SymfonyResponse
    {
        $unitId = $request->integer('unit_id') ?: null;
        $status = $request->string('status')->toString();
        $search = trim($request->string('search')->toString());

        $paginatorQuery = BookLoan::query()
            ->with(['unit:id,code', 'book:id,code,title', 'student:id,nis,name'])
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when(in_array($status, ['borrowed', 'returned'], true), fn (Builder $q) => $q->where('status', $status))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->whereHas('book', fn (Builder $bq) => $bq->where('title', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                        ->orWhereHas('student', fn (Builder $sq) => $sq->where('name', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('borrowed_on')
            ->orderByDesc('id');

        $export = TableExport::respond(
            $request,
            'Daftar Peminjaman Buku',
            in_array($status, ['borrowed', 'returned'], true) ? ($status === 'borrowed' ? 'Masih dipinjam' : 'Sudah kembali') : 'Semua status',
            ['No', 'Unit', 'Kode buku', 'Judul', 'NIS', 'Peminjam', 'Dipinjam', 'Jatuh tempo', 'Kembali', 'Status', 'Denda'],
            fn (): array => TableExport::numbered((clone $paginatorQuery)->get()->map(fn (BookLoan $l): array => [
                $l->unit->code, $l->book->code, $l->book->title, $l->student->nis, $l->student->name,
                $l->borrowed_on->format('d/m/Y'), $l->due_on->format('d/m/Y'), $l->returned_on?->format('d/m/Y'),
                $l->status === 'borrowed' ? 'Dipinjam' : 'Kembali', Money::format((int) $l->fine_amount),
            ])),
        );
        if ($export !== null) {
            return $export;
        }

        $paginator = (clone $paginatorQuery)
            ->paginate(25)
            ->withQueryString();

        $rows = array_values(array_map(fn (BookLoan $l): array => [
            'id' => $l->id,
            'unit' => $l->unit->code,
            'book_title' => $l->book->title,
            'book_code' => $l->book->code,
            'student_name' => $l->student->name,
            'student_nis' => $l->student->nis,
            'borrowed_on' => $l->borrowed_on->toDateString(),
            'due_on' => $l->due_on->toDateString(),
            'returned_on' => $l->returned_on?->toDateString(),
            'status' => $l->status,
            'fine_amount' => $l->fine_amount,
            'notes' => $l->notes,
        ], $paginator->items()));

        $units = array_values(Unit::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name])
            ->all());

        $books = array_values(Book::query()
            ->where('available_stock', '>', 0)
            ->orderBy('title')
            ->limit(200)
            ->get(['id', 'code', 'isbn', 'title', 'available_stock'])
            ->map(fn (Book $b): array => [
                'id' => $b->id,
                'codes' => array_values(array_filter([mb_strtoupper($b->code), $b->isbn !== null ? mb_strtoupper($b->isbn) : null])),
                'label' => "{$b->code} — {$b->title} (tersedia {$b->available_stock})",
            ])
            ->all());

        $students = array_values(Student::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->limit(300)
            ->get(['id', 'nis', 'name'])
            ->map(fn (Student $s): array => ['id' => $s->id, 'label' => "{$s->name} ({$s->nis})"])
            ->all());

        $today = CarbonImmutable::now(AppTimezone::name())->toDateString();

        return Inertia::render('admin/facilities/book-loans', [
            'loans' => [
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
            'units' => $units,
            'books' => $books,
            'students' => $students,
            'today' => $today,
            'finePerDay' => (int) config('sekolah.library.fine_per_day', 2000),
            'defaultDue' => CarbonImmutable::now(AppTimezone::name())->addDays(7)->toDateString(),
            'filters' => [
                'unit_id' => $unitId,
                'status' => $status,
                'search' => $search,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'exists:books,id'],
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'borrowed_on' => ['required', 'date'],
            'due_on' => ['required', 'date', 'after_or_equal:borrowed_on'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], [
            'book_id' => 'buku',
            'student_id' => 'siswa',
            'borrowed_on' => 'tanggal pinjam',
            'due_on' => 'jatuh tempo',
            'notes' => 'catatan',
        ]);

        /** @var array{book_id: int, student_id: int, borrowed_on: string, due_on: string, notes?: string|null} $validated */
        $this->service->borrow($validated, $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Peminjaman buku dicatat.']);

        return back();
    }

    public function returnBook(Request $request, BookLoan $loan): RedirectResponse
    {
        $validated = $request->validate([
            'returned_on' => ['required', 'date'],
            'fine_amount' => ['nullable', 'integer', 'min:0', 'max:10000000'],
        ], [], [
            'returned_on' => 'tanggal kembali',
            'fine_amount' => 'denda',
        ]);

        $this->service->returnBook(
            $loan,
            (string) $validated['returned_on'],
            (int) ($validated['fine_amount'] ?? 0),
            $this->actor($request),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengembalian buku dicatat.']);

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
