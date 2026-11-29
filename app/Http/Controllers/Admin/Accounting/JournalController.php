<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerAccountService;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Akuntansi > Jurnal Pembukuan: jurnal manual berpasangan (ADR-037).
 */
class JournalController extends Controller
{
    public function __construct(private readonly JournalService $journals, private readonly LedgerAccountService $accounts) {}

    public function index(Request $request): Response|HttpResponse
    {
        $unitId = $request->integer('unit') ?: (int) (CashAccountController::unitOptions()[0]['value'] ?? 0);
        $this->accounts->ensureDefaults($unitId);
        $from = $request->date('from')?->toDateString();
        $to = $request->date('to')?->toDateString();
        $search = trim($request->string('search')->toString());

        $query = fn (): Builder => Journal::query()->where('unit_id', $unitId)
            ->when($from !== null, fn (Builder $q) => $q->whereDate('entry_date', '>=', $from))
            ->when($to !== null, fn (Builder $q) => $q->whereDate('entry_date', '<=', $to))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $i) => $i->whereLike('description', "%{$search}%")->orWhereLike('number', "%{$search}%")))
            ->orderByDesc('entry_date')->orderByDesc('id');

        if ($export = TableExport::respond(
            $request, 'Jurnal Pembukuan', 'Jurnal manual', ['No. jurnal', 'Tanggal', 'Keterangan', 'Akun', 'Debit', 'Kredit'],
            function () use ($query): array {
                $rows = [];
                foreach ($query()->with('lines.account:id,code,name')->get() as $j) {
                    foreach ($j->lines as $l) {
                        $rows[] = [$j->number, $j->entry_date->format('d/m/Y'), $j->description, $l->account->label(), $l->debit, $l->credit];
                    }
                }

                return $rows;
            },
        )) {
            return $export;
        }

        $paginator = $query()->with(['lines' => fn ($q) => $q->orderBy('id'), 'lines.account:id,code,name', 'reversedBy:id,reverses_journal_id,number'])->paginate(25)->withQueryString();

        return Inertia::render('admin/accounting/journals', [
            'rows' => [
                'data' => array_values(array_map(fn (Journal $j): array => [
                    'id' => $j->id, 'number' => $j->number, 'date' => $j->entry_date->toDateString(), 'description' => $j->description,
                    'total' => (int) $j->lines->sum('debit'), 'is_reversal' => $j->reverses_journal_id !== null,
                    'reversed' => $j->reversedBy !== null, 'reversal_reason' => $j->reversal_reason,
                    'lines' => $j->lines->map(fn (JournalLine $l): array => ['account' => $l->account->label(), 'debit' => $l->debit, 'credit' => $l->credit, 'memo' => $l->memo])->values()->all(),
                ], $paginator->items())),
                'meta' => [
                    'current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(), 'from' => $paginator->firstItem(), 'to' => $paginator->lastItem(),
                ],
            ],
            'filters' => ['unit' => $unitId, 'from' => $from, 'to' => $to, 'search' => $search],
            'unitOptions' => CashAccountController::unitOptions(),
            'accountOptions' => LedgerAccount::query()->where('unit_id', $unitId)->where('is_active', true)->orderBy('code')->orderBy('id')->get()
                ->map(fn (LedgerAccount $a): array => ['value' => (string) $a->id, 'label' => $a->label()])->values()->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', Rule::exists('units', 'id')->where('is_active', true)],
            'entry_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2', 'max:30'],
            'lines.*.ledger_account_id' => ['required', 'integer', 'exists:ledger_accounts,id'],
            'lines.*.debit' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'lines.*.credit' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'lines.*.memo' => ['nullable', 'string', 'max:150'],
        ], [], [
            'entry_date' => 'tanggal', 'description' => 'keterangan', 'lines' => 'baris jurnal',
            'lines.*.ledger_account_id' => 'akun', 'lines.*.debit' => 'debit', 'lines.*.credit' => 'kredit',
        ]);

        $lines = array_values(array_map(static fn (array $l): array => [
            'ledger_account_id' => (int) $l['ledger_account_id'], 'debit' => (int) ($l['debit'] ?? 0),
            'credit' => (int) ($l['credit'] ?? 0), 'memo' => isset($l['memo']) && trim((string) $l['memo']) !== '' ? trim((string) $l['memo']) : null,
        ], $data['lines']));

        $this->journals->create((int) $data['unit_id'], (string) $data['entry_date'], trim((string) $data['description']), $lines, CashAccountController::actor($request));

        return CashAccountController::done('Jurnal dicatat.');
    }

    public function reverse(Request $request, Journal $journal): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => 'alasan koreksi']);
        $this->journals->reverse($journal, trim((string) $data['reason']), CashAccountController::actor($request));

        return CashAccountController::done('Jurnal dikoreksi dengan jurnal pembalik.');
    }
}
