<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CashAccount;
use App\Models\CashBox;
use App\Models\CashEntry;
use App\Models\FeeType;
use App\Services\Accounting\LedgerReportService;
use App\Services\Reports\ReportExportService;
use App\Support\Money;
use App\Support\PeriodRange;
use App\Support\UnitScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Akuntansi & Kas > Data Transaksi: seluruh entri Buku Kas selain SPP (ADR-050 butir 2).
 */
class TransactionDataController extends Controller
{
    public function __construct(private readonly ReportExportService $exports) {}

    public function index(Request $request): Response
    {
        $f = $this->filters($request);
        $sppAccountIds = $this->sppAccountIds();

        $paginator = $this->query($f, $sppAccountIds)
            ->with(['account:id,code,name', 'cashBox:id,name', 'unit:id,code'])
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        $reversed = CashBookController::reversedIds(
            array_map(static fn (CashEntry $e): int => $e->id, $paginator->items()),
        );

        $rows = array_values(array_map(fn (CashEntry $e): array => [
            'id' => $e->id,
            'unit_code' => $e->unit->code,
            'entry_date' => $e->entry_date->toDateString(),
            'reference_no' => $e->reference_no ?? CashBookController::voucherNumber($e),
            'source_label' => LedgerReportService::SOURCE_LABELS[$e->source_type ?? 'cash_book'] ?? 'Buku Kas',
            'account' => $e->account->label(),
            'cash_box_name' => $e->cashBox->name ?? (CashEntry::BOXES[$e->cash_box] ?? $e->cash_box),
            'direction' => $e->direction,
            'amount' => $e->amount,
            'counterparty' => $e->counterparty,
            'description' => $e->description,
            'is_reversal' => $e->reverses_entry_id !== null,
            'reversed_reason' => $reversed[$e->id] ?? null,
        ], $paginator->items()));

        $summary = $this->summary($f, $sppAccountIds);
        $range = $f['range'];

        $accountOptions = CashAccount::query()
            ->when($f['unit'] !== null, fn (Builder $q) => $q->where('unit_id', $f['unit']))
            ->when($sppAccountIds !== [], fn (Builder $q) => $q->whereNotIn('id', $sppAccountIds))
            ->orderBy('unit_id')->orderBy('direction')->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(fn (CashAccount $a): array => ['value' => (string) $a->id, 'label' => $a->label()])
            ->values()
            ->all();

        $cashBoxOptions = CashBox::query()
            ->when($f['unit'] !== null, fn (Builder $q) => $q->where('unit_id', $f['unit']))
            ->orderBy('unit_id')->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (CashBox $b): array => ['value' => (string) $b->id, 'label' => $b->name])
            ->values()
            ->all();

        $sourceOptions = [];
        foreach (LedgerReportService::SOURCE_FILTERS as $k => $v) {
            if ($k === 'manual') {
                continue;
            }
            $sourceOptions[] = ['value' => $k, 'label' => $v];
        }

        return Inertia::render('admin/accounting/transactions', [
            'rows' => [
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
            'summary' => $summary,
            'filters' => [
                ...$range->toFilters(),
                'unit' => $f['unit'],
                'source' => $f['source'],
                'cash_account_id' => $f['cash_account_id'],
                'cash_box_id' => $f['cash_box_id'],
                'direction' => $f['direction'],
                'search' => $f['search'],
            ],
            'periodLabel' => $range->label,
            'periodOptions' => PeriodRange::options(),
            'unitScoped' => $f['bound_unit'] !== null,
            'unitOptions' => UnitScope::unitOptions(CashAccountController::actor($request), true),
            'sourceOptions' => $sourceOptions,
            'accountOptions' => $accountOptions,
            'cashBoxOptions' => $cashBoxOptions,
        ]);
    }

    public function exportPdf(Request $request): HttpResponse
    {
        [$headers, $rows, $subtitle] = $this->exportData($request);

        return $this->exports->toPdfResponse('data-transaksi-non-spp.pdf', 'Data Transaksi (Selain SPP)', $subtitle, $headers, $rows);
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        [$headers, $rows] = $this->exportData($request);

        return $this->exports->toXlsxResponse('data-transaksi-non-spp.xlsx', $headers, $rows);
    }

    /**
     * @return array{0: list<string>, 1: list<list<string|int|null>>, 2: string}
     */
    private function exportData(Request $request): array
    {
        $f = $this->filters($request);
        $sppAccountIds = $this->sppAccountIds();
        $summary = $this->summary($f, $sppAccountIds);

        $entries = $this->query($f, $sppAccountIds)
            ->with(['account:id,code,name', 'cashBox:id,name', 'unit:id,code'])
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->limit(10000)
            ->get();

        $rows = [];
        foreach ($entries as $e) {
            $sourceLabel = LedgerReportService::SOURCE_LABELS[$e->source_type ?? 'cash_book'] ?? 'Buku Kas';
            $boxName = $e->cashBox->name ?? (CashEntry::BOXES[$e->cash_box] ?? $e->cash_box);
            $rows[] = [
                $e->unit->code,
                $e->entry_date->format('d/m/Y'),
                $e->reference_no ?? CashBookController::voucherNumber($e),
                $sourceLabel,
                $e->account->label(),
                $boxName,
                $e->description,
                $e->direction === CashAccount::IN ? $e->amount : null,
                $e->direction === CashAccount::OUT ? $e->amount : null,
            ];
        }

        $unitName = CashAccountController::unitLabel($f['unit']);
        $subtitle = "{$unitName} · ".$f['range']->label.' · Masuk '.Money::format($summary['total_in']).' · Keluar '.Money::format($summary['total_out']);

        return [
            ['Unit', 'Tanggal', 'No. bukti', 'Sumber', 'Pos akun', 'Rekening', 'Keterangan', 'Masuk (Rp)', 'Keluar (Rp)'],
            $rows,
            $subtitle,
        ];
    }

    /**
     * @return list<int>
     */
    private function sppAccountIds(): array
    {
        $sppFeeIds = FeeType::query()
            ->where('category', 'spp')
            ->pluck('id')
            ->flip()
            ->all();

        if ($sppFeeIds === []) {
            return [];
        }

        return array_values(CashAccount::query()
            ->where('system_key', 'like', 'fee_%')
            ->get(['id', 'system_key'])
            ->filter(static function (CashAccount $a) use ($sppFeeIds): bool {
                $feeId = (int) substr((string) $a->system_key, 4);

                return isset($sppFeeIds[$feeId]);
            })
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all());
    }

    /**
     * @return array{range: PeriodRange, unit: int|null, bound_unit: int|null, source: string|null, cash_account_id: int|null, cash_box_id: int|null, direction: string|null, search: string}
     */
    private function filters(Request $request): array
    {
        $actor = CashAccountController::actor($request);
        $boundUnit = UnitScope::boundUnitId($actor);
        $requestedUnit = $request->integer('unit') ?: null;
        if ($boundUnit !== null && $requestedUnit !== null && $requestedUnit !== $boundUnit) {
            abort(403);
        }

        $sourceRaw = trim($request->string('source')->toString());
        $source = $sourceRaw !== 'manual' && array_key_exists($sourceRaw, LedgerReportService::SOURCE_FILTERS) ? $sourceRaw : null;
        $direction = in_array($request->string('direction')->toString(), [CashAccount::IN, CashAccount::OUT], true)
            ? $request->string('direction')->toString()
            : null;

        return [
            'range' => PeriodRange::fromRequest($request, 'this_month'),
            'unit' => $boundUnit ?? $requestedUnit,
            'bound_unit' => $boundUnit,
            'source' => $source,
            'cash_account_id' => $request->integer('cash_account_id') ?: null,
            'cash_box_id' => $request->integer('cash_box_id') ?: null,
            'direction' => $direction,
            'search' => trim($request->string('search')->toString()),
        ];
    }

    /**
     * @param  array{range: PeriodRange, unit: int|null, source: string|null, cash_account_id: int|null, cash_box_id: int|null, direction: string|null, search: string}  $f
     * @param  list<int>  $sppAccountIds
     * @return Builder<CashEntry>
     */
    private function query(array $f, array $sppAccountIds): Builder
    {
        $range = $f['range'];

        return CashEntry::query()
            ->when($sppAccountIds !== [], fn (Builder $q) => $q->whereNotIn('cash_account_id', $sppAccountIds))
            ->when($f['unit'] !== null, fn (Builder $q) => $q->where('unit_id', $f['unit']))
            ->when($range->start !== null, fn (Builder $q) => $q->where('entry_date', '>=', $range->start->toDateString()))
            ->when($range->end !== null, fn (Builder $q) => $q->where('entry_date', '<', $range->end->addDay()->toDateString()))
            ->when($f['source'] !== null, function (Builder $q) use ($f): void {
                match ($f['source']) {
                    'ppdb' => $q->whereIn('source_type', ['ppdb', 'ppdb_fee', 'ppdb_entrance_fee']),
                    'bos' => $q->whereIn('source_type', ['bos_tranche', 'bos_expense']),
                    'zis' => $q->whereIn('source_type', ['zis_receipt', 'zis_distribution']),
                    'cash_book' => $q->where(fn (Builder $i) => $i->whereNull('source_type')->orWhere('source_type', 'external_income')),
                    default => $q->where('source_type', $f['source']),
                };
            })
            ->when($f['cash_account_id'] !== null, fn (Builder $q) => $q->where('cash_account_id', $f['cash_account_id']))
            ->when($f['cash_box_id'] !== null, fn (Builder $q) => $q->where('cash_box_id', $f['cash_box_id']))
            ->when($f['direction'] !== null, fn (Builder $q) => $q->where('direction', $f['direction']))
            ->when($f['search'] !== '', fn (Builder $q) => $q->where(fn (Builder $i) => $i
                ->whereLike('description', "%{$f['search']}%")
                ->orWhereLike('reference_no', "%{$f['search']}%")
                ->orWhereLike('counterparty', "%{$f['search']}%")));
    }

    /**
     * @param  array{range: PeriodRange, unit: int|null, source: string|null, cash_account_id: int|null, cash_box_id: int|null, direction: string|null, search: string}  $f
     * @param  list<int>  $sppAccountIds
     * @return array{total_in: int, total_out: int, net: int}
     */
    private function summary(array $f, array $sppAccountIds): array
    {
        $row = $this->query($f, $sppAccountIds)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END), 0) AS total_in")
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END), 0) AS total_out")
            ->first();

        $in = (int) ($row?->getAttribute('total_in') ?? 0);
        $out = (int) ($row?->getAttribute('total_out') ?? 0);

        return ['total_in' => $in, 'total_out' => $out, 'net' => $in - $out];
    }
}
