<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\BosActivity;
use App\Models\BosExpense;
use App\Models\BosTranche;
use App\Models\CashEntry;
use App\Models\Unit;
use App\Services\Accounting\BosService;
use App\Services\Accounting\BosSpjQuery;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Reports\ReportExportService;
use App\Support\AppTimezone;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Akuntansi & Kas > Dana BOS Masuk, RKAS BOS, dan BKU BOS (ADR-030 §5). Semua tulis lewat BosService.
 */
class BosController extends Controller
{
    public function __construct(
        private readonly BosService $bos,
        private readonly CashLedgerService $ledger,
        private readonly CashBoxService $cashBoxes,
        private readonly ReportExportService $exports,
    ) {}

    // ── Dana BOS Masuk (termin) ──────────────────────────────────────────

    public function tranches(Request $request): Response
    {
        [$unitId, $year] = $this->scope($request);
        $tranches = $this->tranchesOf($unitId, $year)->get();
        $budgets = $this->budgetByTranche($tranches);
        $spent = $this->spentByTranche($tranches);

        $active = $tranches->whereNull('cancelled_at');

        return Inertia::render('admin/accounting/bos-tranches', [
            'rows' => $tranches->map(fn (BosTranche $t): array => [
                'id' => $t->id, 'name' => $t->name, 'fund_type' => BosTranche::FUND_TYPES[$t->fund_type] ?? $t->fund_type, 'received_date' => $t->received_date->toDateString(),
                'amount' => $t->amount, 'cash_box' => $t->cash_box, 'reference_no' => $t->reference_no, 'notes' => $t->notes,
                'cash_entry_id' => $t->cash_entry_id,
                'budgeted' => $budgets[$t->id] ?? 0, 'spent' => $spent[$t->id] ?? 0,
                'cancelled' => $t->cancelled_at !== null, 'cancel_reason' => $t->cancel_reason,
                'can_cancel' => $t->cancelled_at === null && ($budgets[$t->id] ?? null) === null,
            ])->values()->all(),
            'summary' => [
                'received' => (int) $active->sum('amount'),
                'budgeted' => array_sum(array_intersect_key($budgets, $active->keyBy('id')->all())),
                'spent' => array_sum(array_intersect_key($spent, $active->keyBy('id')->all())),
            ],
            ...$this->scopeProps($unitId, $year),
            'cashBoxOptions' => $unitId === 0 ? [] : $this->cashBoxes->activeOptionsForUnit($unitId),
            'fundTypeOptions' => array_map(fn (string $k, string $v): array => ['value' => $k, 'label' => $v], array_keys(BosTranche::FUND_TYPES), BosTranche::FUND_TYPES),
            'today' => CarbonImmutable::now(AppTimezone::name())->toDateString(),
        ]);
    }

    public function tranchesPdf(Request $request): HttpResponse
    {
        [$unitId, $year] = $this->scope($request);
        $tranches = $this->tranchesOf($unitId, $year)->get();
        $budgets = $this->budgetByTranche($tranches);
        $spent = $this->spentByTranche($tranches);
        $rows = [];
        $no = 0;
        foreach ($tranches as $t) {
            $rows[] = [
                (string) ++$no, $t->received_date->format('d/m/Y'), BosTranche::FUND_TYPES[$t->fund_type] ?? $t->fund_type, $t->name,
                $t->amount, $budgets[$t->id] ?? 0, $t->amount - ($budgets[$t->id] ?? 0), $spent[$t->id] ?? 0,
                $t->cancelled_at !== null ? 'Dibatalkan: '.$t->cancel_reason : '',
            ];
        }

        return $this->exports->toPdfResponse("termin-bos-{$year}.pdf", 'Daftar Pencairan Dana BOS', $this->unitName($unitId)." · Tahun anggaran {$year}",
            ['No', 'Tgl cair', 'Sumber dana', 'Termin', 'Dana cair (Rp)', 'Dialokasikan RKAS (Rp)', 'Sisa pagu bebas (Rp)', 'Realisasi (Rp)', 'Keterangan'], $rows);
    }

    public function spjPdf(Request $request, BosSpjQuery $spj): HttpResponse
    {
        [$unitId, $year] = $this->scope($request);
        $activity = $request->integer('activity') ?: null;
        $rows = $spj->rows(['year' => $year, 'unit' => $unitId, 'activity' => $activity]);

        return $this->exports->toPdfResponse("spj-k7-bos-{$year}.pdf", 'SPJ Belanja Dana BOS (Format K7)', $this->unitName($unitId)." · Tahun anggaran {$year}",
            BosSpjQuery::EXPORT_HEADERS, $spj->exportRows($rows));
    }

    public function storeTranche(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'fiscal_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'fund_type' => ['required', Rule::in(array_keys(BosTranche::FUND_TYPES))],
            'name' => ['required', 'string', 'max:60'],
            'received_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'integer', 'min:1', 'max:10000000000'],
            'cash_box_id' => ['required', 'integer'],
            'reference_no' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], [
            'unit_id' => 'unit', 'fiscal_year' => 'tahun anggaran', 'fund_type' => 'jenis dana', 'name' => 'nama termin', 'received_date' => 'tanggal cair',
            'amount' => 'nominal', 'cash_box_id' => 'rekening', 'reference_no' => 'no. bukti', 'notes' => 'keterangan',
        ]);

        $tranche = $this->bos->receiveTranche([
            'unit_id' => (int) $data['unit_id'], 'fiscal_year' => (int) $data['fiscal_year'], 'fund_type' => (string) $data['fund_type'], 'name' => (string) $data['name'],
            'received_date' => (string) $data['received_date'], 'amount' => (int) $data['amount'], 'cash_box_id' => (int) $data['cash_box_id'],
            'reference_no' => $data['reference_no'] ?? null, 'notes' => $data['notes'] ?? null,
        ], CashAccountController::actor($request));

        return CashAccountController::done('Dana BOS '.$tranche->label().' '.Money::format($tranche->amount).' dicatat ke Buku Kas Umum.');
    }

    public function cancelTranche(Request $request, BosTranche $tranche): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], [], ['reason' => 'alasan']);
        $this->bos->cancelTranche($tranche, (string) $data['reason'], CashAccountController::actor($request));

        return CashAccountController::done('Termin dibatalkan dengan entri pembalik di Buku Kas Umum.');
    }

    // ── RKAS BOS ─────────────────────────────────────────────────────────

    public function rkas(Request $request): Response
    {
        [$unitId, $year] = $this->scope($request);
        $tranches = $this->tranchesOf($unitId, $year)->whereNull('cancelled_at')->get();
        $trancheId = $request->integer('tranche') ?: null;
        if ($trancheId !== null && ! $tranches->contains('id', $trancheId)) {
            $trancheId = null;
        }

        $activities = $this->activities($tranches, $trancheId);

        return Inertia::render('admin/accounting/bos-rkas', [
            'rows' => $activities,
            'tranches' => $tranches->map(fn (BosTranche $t): array => [
                'id' => $t->id, 'name' => $t->name, 'amount' => $t->amount,
                'budgeted' => (int) collect($activities)->where('tranche_id', $t->id)->sum('budget'),
            ])->values()->all(),
            'trancheId' => $trancheId,
            ...$this->scopeProps($unitId, $year),
        ]);
    }

    public function storeActivity(Request $request): RedirectResponse
    {
        $data = $this->validateActivity($request);
        $tranche = BosTranche::query()->findOrFail((int) $request->integer('bos_tranche_id'));
        $this->bos->saveActivity($tranche, $data, CashAccountController::actor($request));

        return CashAccountController::done('Kegiatan RKAS disimpan.');
    }

    public function updateActivity(Request $request, BosActivity $activity): RedirectResponse
    {
        $data = $this->validateActivity($request, false);
        $this->bos->saveActivity($activity->tranche, $data, CashAccountController::actor($request), $activity);

        return CashAccountController::done('Kegiatan RKAS diperbarui.');
    }

    public function destroyActivity(Request $request, BosActivity $activity): RedirectResponse
    {
        $this->bos->deleteActivity($activity, CashAccountController::actor($request));

        return CashAccountController::done('Kegiatan RKAS dihapus.');
    }

    public function rkasPdf(Request $request): HttpResponse
    {
        [$unitId, $year] = $this->scope($request);
        $tranches = $this->tranchesOf($unitId, $year)->whereNull('cancelled_at')->get();
        $rows = [];
        $budget = $spent = 0;
        foreach ($this->activities($tranches, null) as $a) {
            $budget += $a['budget'];
            $spent += $a['spent'];
            $rows[] = [$a['tranche'], (string) $a['code'], $a['name'], $a['budget'], $a['spent'], $a['budget'] - $a['spent'], $a['budget'] > 0 ? round($a['spent'] / $a['budget'] * 100).'%' : '-'];
        }
        $rows[] = ['', '', 'JUMLAH', $budget, $spent, $budget - $spent, $budget > 0 ? round($spent / $budget * 100).'%' : '-'];

        return $this->exports->toPdfResponse(
            "rkas-bos-{$year}.pdf",
            'RKAS & Realisasi Dana BOS',
            $this->unitName($unitId)." · Tahun anggaran {$year}",
            ['Termin', 'Kode', 'Kegiatan', 'Pagu (Rp)', 'Realisasi (Rp)', 'Sisa (Rp)', 'Serapan'],
            $rows,
        );
    }

    // ── BKU BOS ──────────────────────────────────────────────────────────

    public function bku(Request $request): Response
    {
        [$unitId, $year] = $this->scope($request);
        [$opening, $rows] = $this->ledgerRows($unitId, $year);
        $tranches = $this->tranchesOf($unitId, $year)->whereNull('cancelled_at')->get();

        $in = $out = 0;
        foreach ($rows as $r) {
            $r['direction'] === 'in' ? $in += $r['amount'] : $out += $r['amount'];
        }

        return Inertia::render('admin/accounting/bos-bku', [
            'rows' => array_reverse($rows),
            'summary' => ['opening' => $opening, 'in' => $in, 'out' => $out, 'closing' => $opening + $in - $out],
            'activities' => collect($this->activities($tranches, null))->map(fn (array $a): array => [
                'id' => $a['id'], 'name' => $a['tranche'].' · '.($a['code'] !== null ? $a['code'].' · ' : '').$a['name'],
                'left' => $a['budget'] - $a['spent'], 'received_date' => $a['received_date'],
            ])->values()->all(),
            ...$this->scopeProps($unitId, $year),
            'cashBoxOptions' => $unitId === 0 ? [] : $this->cashBoxes->activeOptionsForUnit($unitId),
            'today' => CarbonImmutable::now(AppTimezone::name())->toDateString(),
        ]);
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bos_activity_id' => ['required', 'integer', Rule::exists('bos_activities', 'id')],
            'spent_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'integer', 'min:1', 'max:10000000000'],
            'cash_box_id' => ['required', 'integer'],
            'reference_no' => ['nullable', 'string', 'max:50'],
            'vendor' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:200'],
        ], [], [
            'bos_activity_id' => 'kegiatan', 'spent_date' => 'tanggal', 'amount' => 'nominal', 'cash_box_id' => 'rekening',
            'reference_no' => 'no. bukti', 'vendor' => 'toko/penerima', 'description' => 'uraian belanja',
        ]);

        $expense = $this->bos->recordExpense(BosActivity::query()->findOrFail((int) $data['bos_activity_id']), [
            'spent_date' => (string) $data['spent_date'], 'amount' => (int) $data['amount'], 'cash_box_id' => (int) $data['cash_box_id'],
            'reference_no' => $data['reference_no'] ?? null, 'vendor' => $data['vendor'] ?? null, 'description' => (string) $data['description'],
        ], CashAccountController::actor($request));

        return CashAccountController::done('Belanja BOS '.Money::format($expense->amount).' dicatat.');
    }

    public function cancelExpense(Request $request, BosExpense $expense): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], [], ['reason' => 'alasan']);
        $this->bos->cancelExpense($expense, (string) $data['reason'], CashAccountController::actor($request));

        return CashAccountController::done('Belanja dibatalkan. Pagu kegiatan dan saldo BOS dikembalikan.');
    }

    public function bkuPdf(Request $request): HttpResponse
    {
        [$headers, $rows, $subtitle, $year] = $this->bkuExport($request);

        return $this->exports->toPdfResponse("bku-bos-{$year}.pdf", 'Buku Kas Umum Dana BOS', $subtitle, $headers, $rows);
    }

    public function bkuExcel(Request $request): BinaryFileResponse
    {
        [$headers, $rows, , $year] = $this->bkuExport($request);

        return $this->exports->toXlsxResponse("bku-bos-{$year}.xlsx", $headers, $rows);
    }

    // ── Bantuan ──────────────────────────────────────────────────────────

    /**
     * @return array{0: list<string>, 1: list<list<string|int|null>>, 2: string, 3: int}
     */
    private function bkuExport(Request $request): array
    {
        [$unitId, $year] = $this->scope($request);
        [$opening, $rows] = $this->ledgerRows($unitId, $year);
        $out = [['', '', 'Saldo awal tahun', '', null, null, $opening]];
        $in = $spent = 0;
        foreach ($rows as $r) {
            $r['direction'] === 'in' ? $in += $r['amount'] : $spent += $r['amount'];
            $out[] = [
                CarbonImmutable::parse($r['entry_date'])->format('d/m/Y'), $r['reference_no'] ?? '-', $r['description'], (string) $r['counterparty'],
                $r['direction'] === 'in' ? $r['amount'] : null, $r['direction'] === 'out' ? $r['amount'] : null, $r['running'],
            ];
        }

        return [
            ['Tanggal', 'No. bukti', 'Uraian', 'Penerima / pengirim', 'Penerimaan (Rp)', 'Pengeluaran (Rp)', 'Saldo (Rp)'],
            $out,
            $this->unitName($unitId)." · Tahun anggaran {$year} · Penerimaan ".Money::format($in).' · Pengeluaran '.Money::format($spent).' · Saldo '.Money::format($opening + $in - $spent),
            $year,
        ];
    }

    /**
     * Baris BKU BOS (urut tanggal) dari Buku Kas Umum, termasuk entri pembatalan, dengan saldo berjalan.
     *
     * @return array{0: int, 1: list<array<string, mixed>>}
     */
    private function ledgerRows(int $unitId, int $year): array
    {
        if ($unitId === 0) {
            return [0, []];
        }
        $fundingId = $this->bos->incomeAccount($unitId)->id;
        $start = CarbonImmutable::create($year, 1, 1)->toDateString();
        $end = CarbonImmutable::create($year + 1, 1, 1)->toDateString();

        $opening = (int) CashEntry::query()->where('funding_account_id', $fundingId)->where('entry_date', '<', $start)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0) AS balance")->value('balance');

        $entries = CashEntry::query()->where('funding_account_id', $fundingId)
            ->where('entry_date', '>=', $start)->where('entry_date', '<', $end)
            ->orderBy('entry_date')->orderBy('id')->limit(5000)->get();
        $ids = $entries->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $reversed = CashBookController::reversedIds($ids);
        $expenses = BosExpense::query()->whereIn('cash_entry_id', $ids)->whereNull('cancelled_at')->pluck('id', 'cash_entry_id');

        $running = $opening;
        $rows = [];
        foreach ($entries as $e) {
            $running += $e->signedAmount();
            $rows[] = [
                'id' => $e->id, 'entry_date' => $e->entry_date->toDateString(), 'reference_no' => $e->reference_no,
                'description' => $e->description, 'counterparty' => $e->counterparty, 'cash_box' => $e->cash_box,
                'direction' => $e->direction, 'amount' => $e->amount, 'running' => $running,
                'is_reversal' => $e->reverses_entry_id !== null, 'reversal_reason' => $e->reversal_reason,
                'reversed_reason' => $reversed[$e->id] ?? null,
                'expense_id' => isset($expenses[$e->id]) ? (int) $expenses[$e->id] : null,
            ];
        }

        return [$opening, $rows];
    }

    /**
     * @param  Collection<int, BosTranche>  $tranches
     * @return list<array<string, mixed>>
     */
    private function activities(Collection $tranches, ?int $trancheId): array
    {
        $byId = $tranches->keyBy('id');
        $activities = BosActivity::query()
            ->whereIn('bos_tranche_id', $trancheId !== null ? [$trancheId] : $byId->keys()->all())
            ->withSum(['expenses as spent' => fn (Builder $q) => $q->whereNull('cancelled_at')], 'amount')
            ->withCount('expenses')
            ->orderBy('bos_tranche_id')->orderBy('code')->orderBy('name')->get();

        return array_values($activities->map(function (BosActivity $a) use ($byId): array {
            /** @var BosTranche $t */
            $t = $byId[$a->bos_tranche_id];

            return [
                'id' => $a->id, 'tranche_id' => $a->bos_tranche_id, 'tranche' => $t->name, 'received_date' => $t->received_date->toDateString(),
                'code' => $a->code, 'name' => $a->name, 'notes' => $a->notes, 'budget' => $a->budget,
                'spent' => (int) $a->getAttribute('spent'), 'can_delete' => (int) $a->getAttribute('expenses_count') === 0,
            ];
        })->all());
    }

    /**
     * @return array{code?: string|null, name: string, budget: int, notes?: string|null}
     */
    private function validateActivity(Request $request, bool $withTranche = true): array
    {
        $data = $request->validate([
            ...($withTranche ? ['bos_tranche_id' => ['required', 'integer', Rule::exists('bos_tranches', 'id')->whereNull('cancelled_at')]] : []),
            'code' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:150'],
            'budget' => ['required', 'integer', 'min:1', 'max:10000000000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], ['bos_tranche_id' => 'termin', 'code' => 'kode', 'name' => 'nama kegiatan', 'budget' => 'pagu', 'notes' => 'keterangan']);

        return ['code' => $data['code'] ?? null, 'name' => (string) $data['name'], 'budget' => (int) $data['budget'], 'notes' => $data['notes'] ?? null];
    }

    /**
     * @return Builder<BosTranche>
     */
    private function tranchesOf(int $unitId, int $year): Builder
    {
        return BosTranche::query()->where('unit_id', $unitId)->where('fiscal_year', $year)->orderBy('received_date')->orderBy('id');
    }

    /**
     * @param  Collection<int, BosTranche>  $tranches
     * @return array<int, int>
     */
    private function budgetByTranche(Collection $tranches): array
    {
        return BosActivity::query()->whereIn('bos_tranche_id', $tranches->pluck('id'))->groupBy('bos_tranche_id')
            ->selectRaw('bos_tranche_id, SUM(budget) AS total')->pluck('total', 'bos_tranche_id')
            ->map(fn (mixed $v): int => (int) $v)->all();
    }

    /**
     * @param  Collection<int, BosTranche>  $tranches
     * @return array<int, int>
     */
    private function spentByTranche(Collection $tranches): array
    {
        return BosExpense::query()->join('bos_activities', 'bos_activities.id', '=', 'bos_expenses.bos_activity_id')
            ->whereIn('bos_activities.bos_tranche_id', $tranches->pluck('id'))->whereNull('bos_expenses.cancelled_at')
            ->groupBy('bos_activities.bos_tranche_id')
            ->selectRaw('bos_activities.bos_tranche_id AS tranche_id, SUM(bos_expenses.amount) AS total')
            ->pluck('total', 'tranche_id')->map(fn (mixed $v): int => (int) $v)->all();
    }

    /**
     * BOS selalu per unit dan per tahun anggaran; bawaan = unit aktif pertama dan tahun berjalan.
     *
     * @return array{0: int, 1: int}
     */
    private function scope(Request $request): array
    {
        $units = Unit::query()->where('is_active', true)->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $unit = $request->integer('unit');
        $year = $request->integer('year') ?: CarbonImmutable::now(AppTimezone::name())->year;

        // Tanpa unit aktif: unit 0 → halaman tampil kosong, tanpa membuat pos sistem.
        return [in_array($unit, $units, true) ? $unit : ($units[0] ?? 0), max(2000, min(2100, $year))];
    }

    /**
     * @return array<string, mixed>
     */
    private function scopeProps(int $unitId, int $year): array
    {
        $years = BosTranche::query()->where('unit_id', $unitId)->distinct()->pluck('fiscal_year')
            ->push(CarbonImmutable::now(AppTimezone::name())->year)->push($year)
            ->map(fn (mixed $y): int => (int) $y)->unique()->sortDesc()->values()->all();

        return [
            'filters' => ['unit' => $unitId, 'year' => $year],
            'unitOptions' => CashAccountController::unitOptions(),
            'yearOptions' => $years,
            'balance' => $unitId === 0 ? 0 : $this->ledger->fundingBalance($this->bos->incomeAccount($unitId)->id),
        ];
    }

    private function unitName(int $unitId): string
    {
        return (string) Unit::query()->whereKey($unitId)->value('name');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function boxOptions(): array
    {
        return array_map(fn (string $k, string $v): array => ['value' => $k, 'label' => $v], array_keys(CashEntry::BOXES), CashEntry::BOXES);
    }
}
