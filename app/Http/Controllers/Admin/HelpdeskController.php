<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\HelpdeskTicket;
use App\Models\Unit;
use App\Models\User;
use App\Services\Helpdesk\HelpdeskService;
use App\Support\AppTimezone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengaduan > Buat Pengaduan & Tanggapi Pengaduan.
 */
class HelpdeskController extends Controller
{
    private const CATEGORIES = [
        'fasilitas' => 'Sarana & Fasilitas',
        'akademik' => 'Akademik & KBM',
        'keuangan' => 'Keuangan & Pembayaran',
        'layanan' => 'Layanan & Tata Usaha',
        'lainnya' => 'Lainnya',
    ];

    private const PRIORITIES = [
        'low' => 'Rendah',
        'normal' => 'Normal',
        'high' => 'Mendesak',
    ];

    private const STATUSES = [
        'open' => 'Menunggu',
        'in_progress' => 'Diproses',
        'resolved' => 'Selesai',
        'closed' => 'Ditutup',
    ];

    public function __construct(private readonly HelpdeskService $service) {}

    public function create(Request $request): Response
    {
        $actor = $this->actor($request);
        $tz = AppTimezone::name();

        $myTickets = HelpdeskTicket::query()
            ->with(['unit:id,code', 'responder:id,name'])
            ->where('reporter_user_id', $actor->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (HelpdeskTicket $t): array => $this->serializeTicket($t, $tz))
            ->all();

        return Inertia::render('admin/helpdesk/create', [
            'myTickets' => $myTickets,
            'units' => $this->activeUnits(),
            'categoryOptions' => $this->mapOptions(self::CATEGORIES),
            'priorityOptions' => $this->mapOptions(self::PRIORITIES),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'category' => ['required', Rule::in(array_keys(self::CATEGORIES))],
            'priority' => ['required', Rule::in(array_keys(self::PRIORITIES))],
            'subject' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:2000'],
        ], [], [
            'unit_id' => 'unit',
            'category' => 'kategori',
            'priority' => 'prioritas',
            'subject' => 'judul pengaduan',
            'description' => 'uraian pengaduan',
        ]);

        /** @var array{unit_id?: int|null, category: string, priority: string, subject: string, description: string} $validated */
        $this->service->create($validated, $this->actor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaduan berhasil dikirim.']);

        return back();
    }

    public function index(Request $request): Response
    {
        $ownUnit = $this->ownUnitId($request);
        $unitId = $ownUnit ?? ($request->integer('unit_id') ?: null);
        $status = $request->string('status')->toString();
        $search = trim($request->string('search')->toString());

        $paginator = HelpdeskTicket::query()
            ->with(['unit:id,code', 'reporter:id,name', 'responder:id,name'])
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when(array_key_exists($status, self::STATUSES), fn (Builder $q) => $q->where('status', $status))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('ticket_code', 'like', "%{$search}%")
                        ->orWhere('subject', 'like', "%{$search}%")
                        ->orWhereHas('reporter', fn (Builder $rq) => $rq->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $tz = AppTimezone::name();
        $rows = array_values(array_map(fn (HelpdeskTicket $t): array => $this->serializeTicket($t, $tz), $paginator->items()));

        return Inertia::render('admin/helpdesk/index', [
            'tickets' => [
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
            'units' => array_values(array_filter($this->activeUnits(), fn (array $u): bool => $ownUnit === null || (int) $u['id'] === $ownUnit)),
            'statusOptions' => $this->mapOptions(self::STATUSES),
            'filters' => [
                'unit_id' => $unitId,
                'status' => $status,
                'search' => $search,
            ],
        ]);
    }

    public function respond(Request $request, HelpdeskTicket $ticket): RedirectResponse
    {
        $ownUnit = $this->ownUnitId($request);
        abort_if($ownUnit !== null && $ticket->unit_id !== $ownUnit, 403);
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
            'response' => ['required', 'string', 'max:2000'],
        ], [], [
            'status' => 'status',
            'response' => 'tanggapan',
        ]);

        /** @var array{status: string, response: string} $validated */
        $this->service->respond($ticket, $validated, $this->actor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Tanggapan untuk {$ticket->ticket_code} disimpan."]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTicket(HelpdeskTicket $t, string $tz): array
    {
        return [
            'id' => $t->id,
            'ticket_code' => $t->ticket_code,
            'unit' => $t->unit->code ?? 'Umum',
            'reporter_name' => $t->relationLoaded('reporter') ? $t->reporter->name : null,
            'category' => $t->category,
            'category_label' => self::CATEGORIES[$t->category] ?? $t->category,
            'priority' => $t->priority,
            'priority_label' => self::PRIORITIES[$t->priority] ?? $t->priority,
            'subject' => $t->subject,
            'description' => $t->description,
            'status' => $t->status,
            'status_label' => self::STATUSES[$t->status] ?? $t->status,
            'response' => $t->response,
            'responder_name' => $t->responder?->name,
            'responded_at' => $t->responded_at?->setTimezone($tz)->format('d/m/Y H.i'),
            'created_at' => $t->created_at->setTimezone($tz)->format('d/m/Y H.i'),
        ];
    }

    /**
     * @return list<array{id: int, code: string, name: string}>
     */
    private function activeUnits(): array
    {
        return array_values(Unit::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name])
            ->all());
    }

    /**
     * @param  array<string, string>  $map
     * @return list<array{value: string, label: string}>
     */
    private function mapOptions(array $map): array
    {
        return array_map(
            fn (string $value, string $label): array => ['value' => $value, 'label' => $label],
            array_keys($map),
            array_values($map),
        );
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** Kepala unit (tanpa izin pengaturan) hanya melihat pengaduan unitnya; null = semua unit. */
    private function ownUnitId(Request $request): ?int
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        if ($user->can(Permission::SettingsManage->value)) {
            return null;
        }

        return (int) ($user->staffProfile()->value('unit_id') ?? -1);
    }
}
