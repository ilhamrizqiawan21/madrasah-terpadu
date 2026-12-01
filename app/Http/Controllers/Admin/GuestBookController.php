<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GuestBookEntry;
use App\Models\Unit;
use App\Models\User;
use App\Services\Attendance\GuestBookService;
use App\Support\AppTimezone;
use App\Support\Paginated;
use App\Support\SchoolContext;
use App\Support\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Absensi > Buku Tamu.
 */
class GuestBookController extends Controller
{
    public function __construct(private readonly GuestBookService $service) {}

    public function index(Request $request): Response|SymfonyResponse
    {
        $contextUnitCode = SchoolContext::resolve($request->session())['unit'];
        $unitId = $request->filled('unit_id')
            ? $request->integer('unit_id')
            : ($contextUnitCode !== null ? Unit::query()->where('code', $contextUnitCode)->value('id') : null);
        $unitId = is_int($unitId) ? $unitId : null;

        $date = $request->string('date')->trim()->toString();
        $search = $request->string('search')->trim()->toString();

        $entries = GuestBookEntry::query()
            ->with(['unit:id,code,name', 'recordedBy:id,name'])
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when($date !== '', fn (Builder $q) => $q->whereDate('visit_date', $date))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('visitor_name', 'like', "%{$search}%")
                        ->orWhere('institution', 'like', "%{$search}%")
                        ->orWhere('purpose', 'like', "%{$search}%")
                        ->orWhere('meet_with', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('visit_date')
            ->orderByDesc('arrived_at')
            ->orderByDesc('id');

        $export = TableExport::respond(
            $request,
            'Buku Tamu',
            $date !== '' ? 'Tanggal '.CarbonImmutable::parse($date)->format('d/m/Y') : 'Semua tanggal',
            ['No', 'Tanggal', 'Datang', 'Pulang', 'Nama tamu', 'Instansi', 'Telepon', 'Keperluan', 'Bertemu', 'Catatan'],
            fn (): array => TableExport::numbered((clone $entries)->get()->map(fn (GuestBookEntry $e): array => [
                $e->visit_date->format('d/m/Y'), $e->arrived_at, $e->left_at, $e->visitor_name, $e->institution, $e->phone, $e->purpose, $e->meet_with, $e->notes,
            ])),
        );
        if ($export !== null) {
            return $export;
        }

        $entries = $entries
            ->paginate(25)
            ->withQueryString()
            ->through(fn (GuestBookEntry $entry): array => [
                'id' => $entry->id,
                'unit_id' => $entry->unit_id,
                'unit' => $entry->unit->code,
                'visit_date' => $entry->visit_date->toDateString(),
                'visitor_name' => $entry->visitor_name,
                'institution' => $entry->institution,
                'phone' => $entry->phone,
                'purpose' => $entry->purpose,
                'meet_with' => $entry->meet_with,
                'arrived_at' => $entry->arrived_at,
                'left_at' => $entry->left_at,
                'notes' => $entry->notes,
                'recorded_by' => $entry->recordedBy?->name,
                'photo_url' => $entry->photo_path !== null ? route('admin.guest-book.photo', $entry) : null,
            ]);

        $units = Unit::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name])
            ->values()
            ->all();

        $now = now(AppTimezone::name());

        return Inertia::render('admin/attendance/guest-book', [
            'entries' => Paginated::props($entries),
            'units' => $units,
            'defaults' => [
                'visit_date' => $now->toDateString(),
                'arrived_at' => $now->format('H:i'),
            ],
            'filters' => [
                'unit_id' => $unitId,
                'date' => $date,
                'search' => $search,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $this->service->save(null, $this->validateEntry($request), $actor, $request->file('photo'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kunjungan tamu dicatat.']);

        return back();
    }

    public function update(Request $request, GuestBookEntry $guestBookEntry): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $this->service->save($guestBookEntry, $this->validateEntry($request), $actor, $request->file('photo'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data kunjungan tamu diperbarui.']);

        return back();
    }

    public function checkout(Request $request, GuestBookEntry $guestBookEntry): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $data = $request->validate([
            'left_at' => ['required', 'date_format:H:i'],
        ], [], [
            'left_at' => 'jam keluar',
        ]);

        $this->service->markCheckout($guestBookEntry, (string) $data['left_at'], $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Jam keluar tamu dicatat.']);

        return back();
    }

    public function photo(GuestBookEntry $guestBookEntry): StreamedResponse
    {
        abort_if($guestBookEntry->photo_path === null || ! Storage::disk('local')->exists($guestBookEntry->photo_path), 404);

        return Storage::disk('local')->response($guestBookEntry->photo_path, headers: [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function destroy(Request $request, GuestBookEntry $guestBookEntry): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $this->service->delete($guestBookEntry, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Catatan tamu dihapus.']);

        return back();
    }

    /**
     * @return array{
     *     unit_id: int,
     *     visit_date: string,
     *     visitor_name: string,
     *     institution: ?string,
     *     phone: ?string,
     *     purpose: string,
     *     meet_with: ?string,
     *     arrived_at: string,
     *     left_at: ?string,
     *     notes: ?string
     * }
     */
    private function validateEntry(Request $request): array
    {
        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'visit_date' => ['required', 'date'],
            'visitor_name' => ['required', 'string', 'max:120'],
            'institution' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'purpose' => ['required', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'meet_with' => ['nullable', 'string', 'max:120'],
            'arrived_at' => ['required', 'date_format:H:i'],
            'left_at' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], [
            'unit_id' => 'unit',
            'visit_date' => 'tanggal kunjungan',
            'visitor_name' => 'nama tamu',
            'institution' => 'instansi',
            'phone' => 'nomor HP',
            'purpose' => 'keperluan',
            'photo' => 'foto tamu',
            'meet_with' => 'menemui',
            'arrived_at' => 'jam datang',
            'left_at' => 'jam keluar',
            'notes' => 'catatan',
        ]);

        $nullable = static fn (mixed $v): ?string => is_string($v) && trim($v) !== '' ? trim($v) : null;

        return [
            'unit_id' => (int) $validated['unit_id'],
            'visit_date' => (string) $validated['visit_date'],
            'visitor_name' => trim((string) $validated['visitor_name']),
            'institution' => $nullable($validated['institution'] ?? null),
            'phone' => $nullable($validated['phone'] ?? null),
            'purpose' => trim((string) $validated['purpose']),
            'meet_with' => $nullable($validated['meet_with'] ?? null),
            'arrived_at' => (string) $validated['arrived_at'],
            'left_at' => $nullable($validated['left_at'] ?? null),
            'notes' => $nullable($validated['notes'] ?? null),
        ];
    }
}
