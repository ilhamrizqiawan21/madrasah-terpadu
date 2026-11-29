<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guardian;

use App\Http\Controllers\Controller;
use App\Models\HelpdeskTicket;
use App\Models\User;
use App\Services\Helpdesk\HelpdeskService;
use App\Support\GuardianContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Pengaduan wali ke sekolah; memakai modul helpdesk yang sama dengan staf. */
class ComplaintController extends Controller
{
    private const CATEGORIES = [
        'akademik' => 'Akademik & KBM',
        'keuangan' => 'Keuangan & Pembayaran',
        'fasilitas' => 'Sarana & Fasilitas',
        'layanan' => 'Layanan & Tata Usaha',
        'lainnya' => 'Lainnya',
    ];

    private const STATUSES = [
        'open' => 'Menunggu',
        'in_progress' => 'Diproses',
        'resolved' => 'Selesai',
        'closed' => 'Ditutup',
    ];

    public function __construct(private readonly HelpdeskService $service) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);

        $tickets = HelpdeskTicket::query()
            ->where('reporter_user_id', $user->id)
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn (HelpdeskTicket $t): array => [
                'id' => $t->id,
                'code' => $t->ticket_code,
                'category' => self::CATEGORIES[$t->category] ?? $t->category,
                'subject' => $t->subject,
                'description' => $t->description,
                'status' => $t->status,
                'status_label' => self::STATUSES[$t->status] ?? $t->status,
                'response' => $t->response,
                'created_at' => $t->created_at->toIso8601String(),
                'responded_at' => $t->responded_at?->toIso8601String(),
            ])
            ->all();

        return Inertia::render('guardian/complaints', [
            'tickets' => $tickets,
            'categoryOptions' => collect(self::CATEGORIES)->map(fn (string $label, string $value): array => compact('value', 'label'))->values()->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        $validated = $request->validate([
            'category' => ['required', Rule::in(array_keys(self::CATEGORIES))],
            'subject' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:2000'],
        ], [], [
            'category' => 'kategori',
            'subject' => 'judul',
            'description' => 'uraian',
        ]);

        $this->service->create([
            'unit_id' => GuardianContext::activeStudent($user, $request->session())?->unit_id,
            'category' => $validated['category'],
            'priority' => 'normal',
            'subject' => $validated['subject'],
            'description' => $validated['description'],
        ], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaduan terkirim. Sekolah akan menanggapi di halaman ini.']);

        return back();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
