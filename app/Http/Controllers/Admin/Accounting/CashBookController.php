<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CashAccount;
use App\Models\CashBox;
use App\Models\CashEntry;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\Unit;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Accounting\ManualJournalCashService;
use App\Services\Dashboard\FoundationModulesService;
use App\Services\Reports\ReportExportService;
use App\Services\Settings\SettingsRepository;
use App\Support\AppTimezone;
use App\Support\Money;
use App\Support\PeriodRange;
use App\Support\Terbilang;
use App\Support\UnitScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Akuntansi & Kas > Buku Kas Umum: jurnal kas masuk/keluar dengan saldo berjalan (ADR-030). Baris jurnal
 * manual pada rekening kas ikut tampil dan dihitung (ADR-084); koreksinya tetap dari Jurnal Pembukuan.
 */
class CashBookController extends Controller
{
    private const string SIGNED_SUM = "COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0)";

    public function __construct(
        private readonly CashLedgerService $ledger,
        private readonly CashBoxService $cashBoxes,
        private readonly ReportExportService $exports,
        private readonly SettingsRepository $settings,
        private readonly FoundationModulesService $modules,
        private readonly ManualJournalCashService $manualCash,
    ) {}

    /**
     * Bukti kas masuk/keluar satu entri (A5), dipakai semua menu yang menulis ke Buku Kas Umum.
     */
    public function voucher(CashEntry $entry): HttpResponse
    {
        $entry->load(['account', 'fundingAccount', 'cashBox:id,name', 'recorder:id,name', 'unit:id,name']);
        $identity = $this->settings->identity();
        $isIn = $entry->direction === CashAccount::IN;
        $reversedBy = CashEntry::query()->where('reverses_entry_id', $entry->id)->first();

        $pdf = Pdf::loadView('pdf.cash-voucher', [
            'foundationName' => $identity['foundation_name'] ?: $identity['app_name'],
            'address' => $identity['address'], 'city' => $identity['city'], 'unit' => $entry->unit->name,
            'title' => $isIn ? 'Bukti Kas Masuk' : 'Bukti Kas Keluar',
            'number' => self::voucherNumber($entry),
            'date' => $entry->entry_date->translatedFormat('d F Y'),
            'partyLabel' => $isIn ? 'Diterima dari' : 'Dibayarkan kepada',
            'party' => $entry->counterparty,
            'account' => $entry->account->label(),
            'funding' => ! $isIn ? $entry->fundingAccount->label() : null,
            'description' => $entry->description,
            'box' => $entry->cashBox->name ?? (CashEntry::BOXES[$entry->cash_box] ?? $entry->cash_box),
            'reference' => $entry->reference_no,
            'amount' => Money::format($entry->amount),
            'words' => Terbilang::rupiah($entry->amount),
            'isIn' => $isIn,
            'recorder' => $entry->recorded_by === null ? 'Sistem' : $entry->recorder->name,
            'reversal' => match (true) {
                $reversedBy !== null => 'DIKOREKSI / DIBATALKAN pada '.$reversedBy->entry_date->format('d/m/Y').': '.$reversedBy->reversal_reason,
                $entry->reverses_entry_id !== null => 'Entri koreksi atas '.self::voucherNumber(CashEntry::query()->findOrFail($entry->reverses_entry_id)).': '.$entry->reversal_reason,
                default => null,
            },
        ])->setPaper('a5', 'landscape');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.str_replace('/', '-', self::voucherNumber($entry)).'.pdf"',
        ]);
    }

    public static function voucherNumber(CashEntry $e): string
    {
        return sprintf('%s/%s/%06d', $e->direction === CashAccount::IN ? 'BKM' : 'BKK', $e->entry_date->format('Y/m'), $e->id);
    }

    public function index(Request $request): Response
    {
        $f = $this->filters($request);
        $range = $f['range'];

        $paginator = $this->ordered($this->query($f))->paginate(50)->withQueryString();

        $summary = $this->summary($f);
        // Saldo berjalan hanya bermakna bila tidak disaring arah/kata kunci.
        $running = null;
        if ($f['direction'] === null && $f['search'] === '' && $paginator->isNotEmpty()) {
            $skip = ($paginator->currentPage() - 1) * $paginator->perPage();
            $running = $summary['opening'] + ($skip === 0 ? 0 : (int) $this->query($f)->newQuery()
                ->fromSub($this->ordered($this->query($f))->limit($skip), 'previous_rows')
                ->selectRaw(self::SIGNED_SUM.' AS v')->value('v'));
        }
        $rows = $this->presentMovements(array_values($paginator->items()), $running);

        $unitId = $f['unit'];
        $accounts = $unitId === null ? collect() : CashAccount::query()->where('unit_id', $unitId)->where('is_active', true)
            ->with('allowedFundingAccounts:id')->orderBy('code')->orderBy('name')->get();
        $balances = $unitId === null ? [] : $this->ledger->fundingBalances($unitId);
        $boxBalancesMap = $this->cashBoxes->balancesByUnit($unitId);
        $cashBoxBalances = CashBox::query()
            ->with('unit:id,code')
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->where('is_active', true)
            ->orderBy('unit_id')
            ->orderByDesc('is_default')
            ->orderBy('kind')
            ->orderBy('name')
            ->get(['id', 'unit_id', 'kind', 'name', 'is_default'])
            ->map(fn (CashBox $b): array => [
                'id' => $b->id,
                'unit_code' => $b->unit->code,
                'name' => $b->name,
                'kind' => $b->kind,
                'balance' => $boxBalancesMap[$b->id] ?? 0,
            ])
            ->values()
            ->all();

        $unitModel = $unitId === null ? null : Unit::query()->find($unitId);
        $endDate = $range->end ?? CarbonImmutable::now(AppTimezone::name());
        $cashSummary = $this->modules->cash($unitModel, $range->start, $endDate);

        return Inertia::render('admin/accounting/cash-book', [
            'rows' => [
                'data' => $rows,
                'meta' => [
                    'current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(), 'from' => $paginator->firstItem(), 'to' => $paginator->lastItem(),
                ],
            ],
            'summary' => $summary,
            'cashSummary' => $cashSummary,
            'cashBoxBalances' => $cashBoxBalances,
            'trend' => $this->dailyBalance($f, $summary['opening']),
            'showRunning' => $running !== null,
            'filters' => [...$range->toFilters(), 'unit' => $unitId, 'direction' => $f['direction'], 'box' => $f['box'], 'search' => $f['search']],
            'periodLabel' => $range->label,
            'periodOptions' => PeriodRange::options(),
            'unitOptions' => CashAccountController::unitOptions(),
            'boxOptions' => array_map(fn (string $k, string $v): array => ['value' => $k, 'label' => $v], array_keys(CashEntry::BOXES), CashEntry::BOXES),
            'cashBoxOptions' => $unitId === null ? [] : $this->cashBoxes->activeOptionsForUnit($unitId),
            'expenseAccounts' => $accounts->where('direction', CashAccount::OUT)->whereNull('system_key')->values()->map(fn (CashAccount $a): array => [
                'id' => $a->id, 'name' => $a->label(), 'allowed' => $a->allowedFundingAccounts->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(),
            ])->all(),
            'fundingAccounts' => $accounts->where('direction', CashAccount::IN)->whereNotIn('system_key', CashAccount::RESTRICTED_FUNDING)->values()->map(fn (CashAccount $a): array => [
                'id' => $a->id, 'name' => $a->label(), 'balance' => $balances[$a->id] ?? 0,
            ])->all(),
            'today' => CarbonImmutable::now(AppTimezone::name())->toDateString(),
        ]);
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'cash_account_id' => ['required', 'integer', Rule::exists('cash_accounts', 'id')->where('direction', CashAccount::OUT)->whereNull('system_key')],
            'funding_account_id' => ['required', 'integer', Rule::notIn(CashAccount::query()->whereIn('system_key', CashAccount::RESTRICTED_FUNDING)->pluck('id')->all())],
            'cash_box_id' => ['required', 'integer'],
            'reference_no' => ['nullable', 'string', 'max:50'],
            'counterparty' => ['nullable', 'string', 'max:120'],
            'amount' => ['required', 'integer', 'min:1', 'max:10000000000'],
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:255'],
        ], [], [
            'unit_id' => 'unit', 'cash_account_id' => 'pos pengeluaran', 'funding_account_id' => 'sumber dana', 'cash_box_id' => 'rekening',
            'reference_no' => 'no. bukti', 'counterparty' => 'toko/penerima', 'amount' => 'nominal', 'entry_date' => 'tanggal', 'description' => 'uraian',
        ]);

        $entry = $this->ledger->record([
            'unit_id' => (int) $data['unit_id'], 'entry_date' => (string) $data['entry_date'], 'cash_account_id' => (int) $data['cash_account_id'],
            'amount' => (int) $data['amount'], 'cash_box_id' => (int) $data['cash_box_id'], 'funding_account_id' => (int) $data['funding_account_id'],
            'reference_no' => $data['reference_no'] ?? null, 'counterparty' => $data['counterparty'] ?? null,
            'description' => (string) $data['description'], 'source_type' => 'expense',
        ], CashAccountController::actor($request));

        return CashAccountController::done('Pengeluaran '.Money::format($entry->amount).' dicatat.');
    }

    public function transfer(Request $request): RedirectResponse
    {
        $actor = CashAccountController::actor($request);
        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'from_cash_box_id' => ['required', 'integer', Rule::exists('cash_boxes', 'id')],
            'to_cash_box_id' => ['required', 'integer', Rule::exists('cash_boxes', 'id'), 'different:from_cash_box_id'],
            'amount' => ['required', 'integer', 'min:1', 'max:10000000000'],
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'reference_no' => ['nullable', 'string', 'max:50'],
            'note' => ['required', 'string', 'max:200'],
        ], [], [
            'unit_id' => 'unit',
            'from_cash_box_id' => 'rekening asal',
            'to_cash_box_id' => 'rekening tujuan',
            'amount' => 'nominal',
            'entry_date' => 'tanggal',
            'reference_no' => 'no. bukti',
            'note' => 'uraian mutasi',
        ]);

        $boundUnitId = UnitScope::boundUnitId($actor);
        if ($boundUnitId !== null && (int) $data['unit_id'] !== $boundUnitId) {
            abort(403);
        }

        $from = CashBox::query()->findOrFail((int) $data['from_cash_box_id']);
        $to = CashBox::query()->findOrFail((int) $data['to_cash_box_id']);
        if ($from->unit_id !== (int) $data['unit_id'] || $to->unit_id !== (int) $data['unit_id']) {
            throw ValidationException::withMessages(['to_cash_box_id' => 'Rekening asal dan tujuan harus milik unit yang dipilih.']);
        }

        $this->ledger->transfer(
            $from,
            $to,
            (int) $data['amount'],
            (string) $data['entry_date'],
            (string) $data['note'],
            $actor,
            $data['reference_no'] ?? null,
        );

        return CashAccountController::done('Mutasi '.Money::format((int) $data['amount'])." dari {$from->name} ke {$to->name} dicatat.");
    }

    public function reverse(Request $request, CashEntry $entry): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], [], ['reason' => 'alasan koreksi']);
        if (isset(CashEntry::LOCKED_SOURCES[(string) $entry->source_type])) {
            throw ValidationException::withMessages(['reason' => 'Entri ini dibatalkan dari menu '.CashEntry::LOCKED_SOURCES[(string) $entry->source_type].'.']);
        }
        $this->ledger->reverse($entry, (string) $data['reason'], CashAccountController::actor($request));

        return CashAccountController::done('Entri dikoreksi dengan entri pembalik. Riwayat aslinya tetap tercatat.');
    }

    public function exportPdf(Request $request): HttpResponse
    {
        [$headers, $rows, $subtitle] = $this->exportData($request);

        return $this->exports->toPdfResponse('buku-kas-umum.pdf', 'Buku Kas Umum', $subtitle, $headers, $rows);
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        [$headers, $rows] = $this->exportData($request);

        return $this->exports->toXlsxResponse('buku-kas-umum.xlsx', $headers, $rows);
    }

    /**
     * @return array{0: list<string>, 1: list<list<string|int|null>>, 2: string}
     */
    private function exportData(Request $request): array
    {
        $f = $this->filters($request);
        $summary = $this->summary($f);
        $balance = $summary['opening'];
        $rows = [['', '', 'Saldo awal periode', '', null, null, $balance]];
        $withBalance = $f['direction'] === null && $f['search'] === '';
        $movements = array_values($this->ordered($this->query($f))->limit(10000)->get()->all());
        foreach ($this->presentMovements($movements, $withBalance ? $balance : null) as $row) {
            $isIn = $row['direction'] === CashAccount::IN;
            $rows[] = [
                CarbonImmutable::parse((string) $row['entry_date'])->format('d/m/Y'), $row['reference_no'] ?? '-', $row['account'],
                $row['description'].($row['counterparty'] !== null ? ' · '.$row['counterparty'] : ''),
                $isIn ? $row['amount'] : null,
                $isIn ? null : $row['amount'],
                $row['running'],
            ];
        }

        $unitName = CashAccountController::unitLabel($f['unit']);
        $subtitle = "{$unitName} · ".$f['range']->label.' · Masuk '.Money::format($summary['in']).' · Keluar '.Money::format($summary['out']).' · Saldo akhir '.Money::format($summary['closing']);

        return [['Tanggal', 'No. bukti', 'Pos akun', 'Uraian', 'Masuk (Rp)', 'Keluar (Rp)', 'Saldo (Rp)'], $rows, $subtitle];
    }

    /**
     * @return array{range: PeriodRange, unit: int|null, direction: string|null, box: string|null, search: string}
     */
    private function filters(Request $request): array
    {
        $direction = in_array($request->string('direction')->toString(), [CashAccount::IN, CashAccount::OUT], true) ? $request->string('direction')->toString() : null;
        $box = array_key_exists($request->string('box')->toString(), CashEntry::BOXES) ? $request->string('box')->toString() : null;

        return [
            'range' => PeriodRange::fromRequest($request, 'this_month'),
            'unit' => $request->integer('unit') ?: null,
            'direction' => $direction,
            'box' => $box,
            'search' => trim($request->string('search')->toString()),
        ];
    }

    /**
     * Unit + kas saja (dasar saldo): entri Buku Kas digabung baris kas jurnal manual.
     *
     * @param  array{unit: int|null, box: string|null}  $f
     */
    private function scoped(array $f): QueryBuilder
    {
        return $this->manualCash->cashBookQuery($f['unit'])
            ->when($f['box'] !== null, fn (QueryBuilder $q) => $q->where('cash_box', $f['box']));
    }

    /**
     * @param  array{range: PeriodRange, unit: int|null, direction: string|null, box: string|null, search: string}  $f
     */
    private function periodScoped(array $f): QueryBuilder
    {
        $range = $f['range'];

        return $this->scoped($f)
            ->when($range->start !== null, fn (QueryBuilder $q) => $q->where('entry_date', '>=', $range->start?->toDateString()))
            ->when($range->end !== null, fn (QueryBuilder $q) => $q->where('entry_date', '<', $range->end?->addDay()->toDateString()));
    }

    /**
     * @param  array{range: PeriodRange, unit: int|null, direction: string|null, box: string|null, search: string}  $f
     */
    private function query(array $f): QueryBuilder
    {
        return $this->periodScoped($f)
            ->when($f['direction'] !== null, fn (QueryBuilder $q) => $q->where('direction', $f['direction']))
            ->when($f['search'] !== '', fn (QueryBuilder $q) => $q->where(fn (QueryBuilder $i) => $i->whereLike('description', "%{$f['search']}%")
                ->orWhereLike('reference_no', "%{$f['search']}%")->orWhereLike('counterparty', "%{$f['search']}%")));
    }

    private function ordered(QueryBuilder $query): QueryBuilder
    {
        return $query->orderBy('entry_date')->orderBy('origin')->orderBy('row_id');
    }

    /**
     * @param  list<object>  $movements
     * @return list<array<string, mixed>>
     */
    private function presentMovements(array $movements, ?int $running): array
    {
        $ids = ['entry' => [], 'journal' => []];
        foreach ($movements as $m) {
            $ids[(string) data_get($m, 'origin')][] = (int) data_get($m, 'row_id');
        }
        $entries = CashEntry::query()->whereIn('id', $ids['entry'])
            ->with(['account:id,code,name', 'fundingAccount:id,name', 'recorder:id,name', 'cashBox:id,name'])->get()->keyBy('id');
        $reversed = self::reversedIds($ids['entry']);
        $lines = JournalLine::query()->whereIn('id', $ids['journal'])->get()->keyBy('id');
        $journals = Journal::query()->whereIn('id', $lines->pluck('journal_id')->unique())
            ->with(['lines' => fn ($q) => $q->orderBy('id'), 'lines.account:id,code,name', 'reversedBy:id,reverses_journal_id,reversal_reason', 'author:id,name'])
            ->get()->keyBy('id');
        $boxNames = CashBox::query()->whereIn('ledger_account_id', $lines->pluck('ledger_account_id')->unique())
            ->orderByDesc('id')->pluck('name', 'ledger_account_id');

        $rows = [];
        foreach ($movements as $m) {
            $rowId = (int) data_get($m, 'row_id');
            $amount = (int) data_get($m, 'amount');
            $isIn = data_get($m, 'direction') === CashAccount::IN;
            if ($running !== null) {
                $running += $isIn ? $amount : -$amount;
            }
            if (data_get($m, 'origin') === 'entry') {
                $rows[] = self::present($entries->get($rowId) ?? CashEntry::query()->findOrFail($rowId), $reversed, $running);

                continue;
            }

            $line = $lines->get($rowId) ?? JournalLine::query()->findOrFail($rowId);
            $journal = $journals->get($line->journal_id) ?? Journal::query()->findOrFail($line->journal_id);
            // Akun lawan: sisi seberang baris kas ini; bila tidak ada, semua akun lain di jurnal itu.
            $others = $journal->lines->where('ledger_account_id', '!=', $line->ledger_account_id);
            $counter = $others->filter(fn (JournalLine $l): bool => $isIn ? $l->credit > 0 : $l->debit > 0);
            $labels = ($counter->isNotEmpty() ? $counter : $others)->map(fn (JournalLine $l): string => $l->account->label())->unique()->implode(', ');
            $rows[] = [
                'id' => $rowId,
                'origin' => 'journal',
                'unit_id' => $journal->unit_id,
                'entry_date' => $journal->entry_date->toDateString(),
                'reference_no' => $journal->number,
                'account' => $labels !== '' ? $labels : $line->account->label(),
                'funding' => null,
                'description' => $journal->description,
                'counterparty' => null,
                'cash_box' => (string) data_get($m, 'cash_box'),
                'cash_box_name' => (string) ($boxNames[$line->ledger_account_id] ?? ''),
                'direction' => $isIn ? CashAccount::IN : CashAccount::OUT,
                'amount' => $amount,
                'running' => $running,
                'is_reversal' => $journal->reverses_journal_id !== null,
                'reversal_reason' => $journal->reversal_reason,
                'reversed_reason' => $journal->reversedBy?->reversal_reason,
                'can_reverse' => false,
                'recorder' => $journal->author->name,
            ];
        }

        return $rows;
    }

    /**
     * Saldo akhir tiap hari yang ada transaksinya dalam periode (untuk grafik garis), maks. 400 titik.
     *
     * @param  array{range: PeriodRange, unit: int|null, direction: string|null, box: string|null, search: string}  $f
     * @return list<array{date: string, value: int}>
     */
    private function dailyBalance(array $f, int $opening): array
    {
        $range = $f['range'];
        $days = $this->periodScoped($f)->groupBy('entry_date')->orderBy('entry_date')
            ->selectRaw('entry_date, '.self::SIGNED_SUM.' AS v')->get();
        $balance = $opening;
        $out = [];
        if ($range->start !== null && $days->isNotEmpty()) {
            $out[] = ['date' => $range->start->toDateString(), 'value' => $opening];
        }
        foreach ($days as $day) {
            $balance += (int) $day->v;
            $out[] = ['date' => substr((string) $day->entry_date, 0, 10), 'value' => $balance];
        }

        return array_slice($out, -400);
    }

    /**
     * @param  array{range: PeriodRange, unit: int|null, direction: string|null, box: string|null, search: string}  $f
     * @return array{opening: int, in: int, out: int, closing: int}
     */
    private function summary(array $f): array
    {
        $start = $f['range']->start;
        $opening = $start === null ? 0 : (int) $this->scoped($f)->where('entry_date', '<', $start->toDateString())->selectRaw(self::SIGNED_SUM.' AS v')->value('v');
        $period = $this->periodScoped($f)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END), 0) AS total_in")
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END), 0) AS total_out")
            ->first();
        $in = (int) ($period->total_in ?? 0);
        $out = (int) ($period->total_out ?? 0);

        return ['opening' => $opening, 'in' => $in, 'out' => $out, 'closing' => $opening + $in - $out];
    }

    /**
     * @param  array<int>  $ids
     * @return array<int, string> id entri asli => alasan koreksi
     */
    public static function reversedIds(array $ids): array
    {
        return $ids === [] ? [] : CashEntry::query()->whereIn('reverses_entry_id', $ids)
            ->pluck('reversal_reason', 'reverses_entry_id')->map(fn (mixed $r): string => (string) $r)->all();
    }

    /**
     * @param  array<int, string>  $reversed
     * @return array<string, mixed>
     */
    public static function present(CashEntry $e, array $reversed, ?int $running = null): array
    {
        return [
            'id' => $e->id,
            'origin' => 'entry',
            'unit_id' => $e->unit_id,
            'entry_date' => $e->entry_date->toDateString(),
            'reference_no' => $e->reference_no,
            'account' => $e->account->label(),
            'funding' => $e->direction === CashAccount::OUT ? $e->fundingAccount->name : null,
            'description' => $e->description,
            'counterparty' => $e->counterparty,
            'cash_box' => $e->cash_box,
            'cash_box_name' => $e->relationLoaded('cashBox') && $e->cashBox !== null ? $e->cashBox->name : (CashEntry::BOXES[$e->cash_box] ?? $e->cash_box),
            'direction' => $e->direction,
            'amount' => $e->amount,
            'running' => $running,
            'is_reversal' => $e->reverses_entry_id !== null,
            'reversal_reason' => $e->reversal_reason,
            'reversed_reason' => $reversed[$e->id] ?? null,
            'can_reverse' => $e->reverses_entry_id === null && ! isset($reversed[$e->id]) && ! isset(CashEntry::LOCKED_SOURCES[(string) $e->source_type]),
            'recorder' => $e->relationLoaded('recorder') ? ($e->recorded_by === null ? 'Sistem' : $e->recorder->name) : null,
        ];
    }
}
