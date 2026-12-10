<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\LedgerAccount;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerAccountService;
use App\Services\Accounting\LedgerReportService;
use App\Support\TableExport;
use App\Support\UnitScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Akuntansi > Jurnal Pembukuan: jurnal terintegrasi (Buku Kas + manual, ADR-037 & ADR-050).
 */
class JournalController extends Controller
{
    public function __construct(
        private readonly JournalService $journals,
        private readonly LedgerAccountService $accounts,
        private readonly LedgerReportService $reports,
    ) {}

    public function index(Request $request): Response|HttpResponse
    {
        $actor = CashAccountController::actor($request);
        $boundUnitId = UnitScope::boundUnitId($actor);
        $requestedUnit = $request->integer('unit') ?: null;

        if ($boundUnitId !== null && $requestedUnit !== null && $requestedUnit !== $boundUnitId) {
            abort(403);
        }

        $unitOptions = UnitScope::unitOptions($actor, true);
        $unitId = $boundUnitId ?? ($requestedUnit ?: (int) ($unitOptions[0]['value'] ?? 0));
        $this->accounts->ensureDefaults($unitId);

        $from = $request->date('from')?->toDateString();
        $to = $request->date('to')?->toDateString();
        $rawSource = trim($request->string('source')->toString());
        $source = array_key_exists($rawSource, LedgerReportService::SOURCE_FILTERS) ? $rawSource : null;
        $accountId = $request->integer('account') ?: null;
        $search = trim($request->string('search')->toString());

        $filters = [
            'from' => $from,
            'to' => $to,
            'source' => $source,
            'account_id' => $accountId,
            'search' => $search,
        ];

        $unitName = CashAccountController::unitLabel($unitId);
        if ($export = TableExport::respond(
            $request,
            'Jurnal Pembukuan',
            "{$unitName} · Jurnal terintegrasi (Buku Kas & manual)",
            ['No. bukti', 'Tanggal', 'Sumber', 'Keterangan', 'Akun', 'Debit', 'Kredit'],
            fn (): array => $this->reports->exportJournals($unitId, $filters),
        )) {
            return $export;
        }

        return Inertia::render('admin/accounting/journals', [
            'rows' => $this->reports->journals($unitId, $filters, 25),
            'filters' => [
                'unit' => $unitId,
                'from' => $from,
                'to' => $to,
                'source' => $source,
                'account' => $accountId,
                'search' => $search,
            ],
            'unitScoped' => $boundUnitId !== null,
            'unitOptions' => $unitOptions,
            'sourceOptions' => array_map(
                fn (string $k, string $v): array => ['value' => $k, 'label' => $v],
                array_keys(LedgerReportService::SOURCE_FILTERS),
                LedgerReportService::SOURCE_FILTERS,
            ),
            'accountOptions' => LedgerAccount::query()->where('unit_id', $unitId)->where('is_active', true)->orderBy('code')->orderBy('id')->get()
                ->map(fn (LedgerAccount $a): array => ['value' => (string) $a->id, 'label' => $a->label()])->values()->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = CashAccountController::actor($request);
        $boundUnitId = UnitScope::boundUnitId($actor);

        $data = $request->validate([
            'unit_id' => ['required', Rule::exists('units', 'id')->where('is_active', true)],
            ...self::bodyRules(),
        ], [], self::bodyAttributes());

        if ($boundUnitId !== null && (int) $data['unit_id'] !== $boundUnitId) {
            abort(403);
        }

        $lines = self::normalizeLines($data['lines']);

        $this->journals->create((int) $data['unit_id'], (string) $data['entry_date'], trim((string) $data['description']), $lines, $actor);

        return CashAccountController::done('Jurnal dicatat.');
    }

    public function reverse(Request $request, Journal $journal): RedirectResponse
    {
        $actor = CashAccountController::actor($request);
        $boundUnitId = UnitScope::boundUnitId($actor);
        if ($boundUnitId !== null && $journal->unit_id !== $boundUnitId) {
            abort(403);
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => 'alasan koreksi']);
        $this->journals->reverse($journal, trim((string) $data['reason']), $actor);

        return CashAccountController::done('Jurnal dikoreksi dengan jurnal pembalik.');
    }

    /** Edit jurnal manual (ADR-078): balik jurnal lama + catat jurnal baru. */
    public function update(Request $request, Journal $journal): RedirectResponse
    {
        $actor = CashAccountController::actor($request);
        $boundUnitId = UnitScope::boundUnitId($actor);
        if ($boundUnitId !== null && $journal->unit_id !== $boundUnitId) {
            abort(403);
        }

        $data = $request->validate([
            ...self::bodyRules(),
            'reason' => ['required', 'string', 'max:200'],
        ], [], self::bodyAttributes() + ['reason' => 'alasan perubahan']);

        $this->journals->amend(
            $journal,
            (string) $data['entry_date'],
            trim((string) $data['description']),
            self::normalizeLines($data['lines']),
            trim((string) $data['reason']),
            $actor,
        );

        return CashAccountController::done('Jurnal diubah. Jurnal lama dibalik dan jurnal baru dicatat.');
    }

    /** Pindah unit (ADR-079): balik di unit asal, catat ulang di unit tujuan. Hanya akun lintas unit. */
    public function moveUnit(Request $request, Journal $journal): RedirectResponse
    {
        $actor = CashAccountController::actor($request);
        if (UnitScope::boundUnitId($actor) !== null) {
            abort(403);
        }

        $data = $request->validate([
            'unit_id' => ['required', Rule::exists('units', 'id')->where('is_active', true)],
            'reason' => ['required', 'string', 'max:200'],
        ], [], ['unit_id' => 'unit tujuan', 'reason' => 'alasan pemindahan']);

        $this->accounts->ensureDefaults((int) $data['unit_id']);
        $this->journals->moveToUnit($journal, (int) $data['unit_id'], trim((string) $data['reason']), $actor);

        return CashAccountController::done('Jurnal dipindahkan ke unit tujuan. Jurnal lama dibalik dan jurnal baru dicatat.');
    }

    /** @return array<string, list<mixed>> */
    private static function bodyRules(): array
    {
        return [
            'entry_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2', 'max:30'],
            'lines.*.ledger_account_id' => ['required', 'integer', 'exists:ledger_accounts,id'],
            'lines.*.debit' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'lines.*.credit' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'lines.*.memo' => ['nullable', 'string', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    private static function bodyAttributes(): array
    {
        return [
            'entry_date' => 'tanggal', 'description' => 'keterangan', 'lines' => 'baris jurnal',
            'lines.*.ledger_account_id' => 'akun', 'lines.*.debit' => 'debit', 'lines.*.credit' => 'kredit',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $raw
     * @return list<array{ledger_account_id: int, debit: int, credit: int, memo: string|null}>
     */
    private static function normalizeLines(array $raw): array
    {
        return array_map(static fn (array $l): array => [
            'ledger_account_id' => (int) $l['ledger_account_id'], 'debit' => (int) ($l['debit'] ?? 0),
            'credit' => (int) ($l['credit'] ?? 0), 'memo' => isset($l['memo']) && trim((string) $l['memo']) !== '' ? trim((string) $l['memo']) : null,
        ], $raw);
    }
}
