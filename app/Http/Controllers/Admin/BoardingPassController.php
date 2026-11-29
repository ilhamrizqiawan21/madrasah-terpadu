<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BoardingPass;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Dormitory\BoardingPassService;
use App\Services\Settings\SettingsRepository;
use App\Support\AppTimezone;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kesiswaan & Asrama > Izin Pulang Asrama.
 */
class BoardingPassController extends Controller
{
    private const STATUSES = [
        'out' => 'Sedang Pulang',
        'returned' => 'Sudah Kembali',
        'cancelled' => 'Dibatalkan',
    ];

    public function __construct(private readonly BoardingPassService $service) {}

    public function index(Request $request): Response
    {
        $unitId = $request->integer('unit_id') ?: null;
        $status = $request->string('status')->toString();
        $search = trim($request->string('search')->toString());
        // Kode surat izin (IZN-00012-AB3F) dicari langsung menurut nomornya.
        $tokenId = preg_match('/^IZN-0*(\d+)/i', $search, $token) === 1 ? (int) $token[1] : null;

        $paginator = BoardingPass::query()
            ->with(['unit:id,code,name', 'student:id,nis,name'])
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when(array_key_exists($status, self::STATUSES), fn (Builder $q) => $q->where('status', $status))
            ->when($tokenId !== null, fn (Builder $q) => $q->whereKey($tokenId))
            ->when($search !== '' && $tokenId === null, function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('pickup_name', 'like', "%{$search}%")
                        ->orWhere('reason', 'like', "%{$search}%")
                        ->orWhereHas('student', fn (Builder $sq) => $sq
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('nis', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('departure_date')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $tz = AppTimezone::name();

        $rows = array_values(array_map(fn (BoardingPass $p): array => [
            'id' => $p->id,
            'unit_id' => $p->unit_id,
            'unit' => $p->unit->code,
            'student_id' => $p->student_id,
            'student_name' => $p->student->name,
            'student_nis' => $p->student->nis,
            'token' => $p->token(),
            'reason' => $p->reason,
            'pickup_name' => $p->pickup_name,
            'pickup_relation' => $p->pickup_relation,
            'departure_date' => $p->departure_date->toDateString(),
            'expected_return_date' => $p->expected_return_date->toDateString(),
            'returned_at' => $p->returned_at?->setTimezone($tz)->format('d/m/Y H.i'),
            'status' => $p->status,
            'status_label' => self::STATUSES[$p->status] ?? $p->status,
            'notes' => $p->notes,
        ], $paginator->items()));

        $units = Unit::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name])
            ->all();

        $students = Student::query()
            ->with('unit:id,code')
            ->where('status', 'active')
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->orderBy('name')
            ->limit(300)
            ->get(['id', 'unit_id', 'nis', 'name'])
            ->map(fn (Student $s): array => [
                'id' => $s->id,
                'label' => "{$s->name} ({$s->nis} · {$s->unit->code})",
            ])
            ->all();

        return Inertia::render('admin/dormitory/boarding-passes', [
            'passes' => [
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
            'students' => $students,
            'today' => CarbonImmutable::now($tz)->toDateString(),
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
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'reason' => ['required', 'string', 'max:255'],
            'pickup_name' => ['required', 'string', 'max:120'],
            'pickup_relation' => ['nullable', 'string', 'max:60'],
            'departure_date' => ['required', 'date'],
            'expected_return_date' => ['required', 'date', 'after_or_equal:departure_date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], [
            'student_id' => 'santri',
            'reason' => 'keperluan pulang',
            'pickup_name' => 'nama penjemput',
            'pickup_relation' => 'hubungan penjemput',
            'departure_date' => 'tanggal pulang',
            'expected_return_date' => 'rencana kembali',
            'notes' => 'catatan',
        ]);

        /** @var array{student_id: int, reason: string, pickup_name: string, pickup_relation?: string|null, departure_date: string, expected_return_date: string, notes?: string|null} $validated */
        $this->service->create($validated, $this->actor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Izin pulang asrama berhasil dicatat.']);

        return back();
    }

    public function pdf(BoardingPass $boardingPass, SettingsRepository $settings): HttpResponse
    {
        $boardingPass->load(['student:id,name,nis', 'unit:id,name', 'recorder:id,name']);
        $identity = $settings->identity();
        $classroom = Enrollment::query()->with('classroom:id,name')->where('student_id', $boardingPass->student_id)
            ->whereHas('academicYear', fn (Builder $q) => $q->where('is_active', true))->first()?->classroom->name;

        $pdf = Pdf::loadView('pdf.boarding-pass', [
            'schoolName' => $identity['foundation_name'] ?: $identity['app_name'],
            'pass' => $boardingPass,
            'classroom' => $classroom,
            'token' => $boardingPass->token(),
        ])->setPaper('a5', 'portrait');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="surat-izin-'.$boardingPass->token().'.pdf"',
        ]);
    }

    public function markReturned(Request $request, BoardingPass $boardingPass): RedirectResponse
    {
        $this->service->markReturned($boardingPass, $this->actor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Santri ditandai telah kembali ke asrama.']);

        return back();
    }

    public function cancel(Request $request, BoardingPass $boardingPass): RedirectResponse
    {
        $this->service->cancel($boardingPass, $this->actor($request));

        Inertia::flash('toast', ['type' => 'info', 'message' => 'Izin pulang dibatalkan.']);

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
