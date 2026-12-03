<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CashEntry;
use App\Models\Unit;
use App\Models\ZisTransaction;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\ZisService;
use App\Services\Reports\ReportExportService;
use App\Support\AppTimezone;
use App\Support\Money;
use App\Support\PeriodRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Akuntansi & Kas > Zakat & Infak (ZIS): penerimaan dan penyaluran per kategori (ADR-030 §6).
 */
class ZisController extends Controller
{
    public function __construct(
        private readonly ZisService $zis,
        private readonly CashBoxService $cashBoxes,
        private readonly ReportExportService $exports,
    ) {}

    public function index(Request $request): Response
    {
        $f = $this->filters($request);
        $paginator = $this->query($f)->with('recorder:id,name')
            ->orderByDesc('transaction_date')->orderByDesc('id')
            ->paginate(50)->withQueryString();

        $totals = $this->query([...$f, 'kind' => null])->whereNull('cancelled_at')
            ->groupBy('kind')->selectRaw('kind, SUM(amount) AS total')->pluck('total', 'kind');

        return Inertia::render('admin/accounting/zis', [
            'rows' => [
                'data' => array_map(fn (ZisTransaction $t): array => self::present($t), $paginator->items()),
                'meta' => [
                    'current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(), 'from' => $paginator->firstItem(), 'to' => $paginator->lastItem(),
                ],
            ],
            'balances' => $f['unit'] === 0 ? [] : $this->zis->balances($f['unit']),
            'summary' => ['in' => (int) ($totals[ZisTransaction::RECEIPT] ?? 0), 'out' => (int) ($totals[ZisTransaction::DISTRIBUTION] ?? 0)],
            'filters' => [...$f['range']->toFilters(), 'unit' => $f['unit'], 'kind' => $f['kind'], 'category' => $f['category'], 'search' => $f['search']],
            'periodLabel' => $f['range']->label,
            'periodOptions' => PeriodRange::options(),
            'unitOptions' => CashAccountController::unitOptions(),
            'categoryOptions' => self::options(ZisTransaction::CATEGORIES),
            'donorOptions' => self::options(ZisTransaction::DONOR_TYPES),
            'recipientOptions' => self::options(ZisTransaction::RECIPIENT_TYPES),
            'cashBoxesByUnit' => $this->cashBoxes->activeOptionsByUnit($f['unit']),
            'today' => CarbonImmutable::now(AppTimezone::name())->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'kind' => ['required', Rule::in([ZisTransaction::RECEIPT, ZisTransaction::DISTRIBUTION])],
            'category' => ['required', Rule::in(array_keys(ZisTransaction::CATEGORIES))],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'integer', 'min:1', 'max:10000000000'],
            'cash_box_id' => ['required', 'integer'],
            'party_type' => ['required', 'string', 'max:20'],
            'party_name' => ['required', 'string', 'max:120'],
            'reference_no' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:200'],
        ], [], [
            'unit_id' => 'unit', 'category' => 'kategori', 'transaction_date' => 'tanggal', 'amount' => 'nominal',
            'cash_box_id' => 'rekening', 'party_type' => 'golongan', 'party_name' => 'nama', 'reference_no' => 'no. bukti', 'notes' => 'keterangan',
        ]);

        $trx = $this->zis->record([
            'unit_id' => (int) $data['unit_id'], 'kind' => (string) $data['kind'], 'category' => (string) $data['category'],
            'transaction_date' => (string) $data['transaction_date'], 'amount' => (int) $data['amount'], 'cash_box_id' => (int) $data['cash_box_id'],
            'party_type' => (string) $data['party_type'], 'party_name' => (string) $data['party_name'],
            'reference_no' => $data['reference_no'] ?? null, 'notes' => $data['notes'] ?? null,
        ], CashAccountController::actor($request));

        $what = $trx->kind === ZisTransaction::RECEIPT ? 'Penerimaan' : 'Penyaluran';

        return CashAccountController::done("{$what} ".ZisTransaction::CATEGORIES[$trx->category].' '.Money::format($trx->amount).' dicatat.');
    }

    public function cancel(Request $request, ZisTransaction $transaction): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], [], ['reason' => 'alasan']);
        $this->zis->cancel($transaction, (string) $data['reason'], CashAccountController::actor($request));

        return CashAccountController::done('Transaksi ZIS dibatalkan dengan entri pembalik.');
    }

    public function exportPdf(Request $request): HttpResponse
    {
        [$headers, $rows, $subtitle] = $this->exportData($request);

        return $this->exports->toPdfResponse('zis.pdf', 'Penerimaan & Penyaluran ZIS', $subtitle, $headers, $rows);
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        [$headers, $rows] = $this->exportData($request);

        return $this->exports->toXlsxResponse('zis.xlsx', $headers, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(ZisTransaction $t): array
    {
        $types = $t->kind === ZisTransaction::RECEIPT ? ZisTransaction::DONOR_TYPES : ZisTransaction::RECIPIENT_TYPES;

        return [
            'id' => $t->id, 'kind' => $t->kind, 'category' => ZisTransaction::CATEGORIES[$t->category] ?? $t->category,
            'transaction_date' => $t->transaction_date->toDateString(), 'amount' => $t->amount, 'cash_box' => $t->cash_box,
            'party_type' => $types[$t->party_type] ?? $t->party_type, 'party_name' => $t->party_name,
            'reference_no' => $t->reference_no, 'notes' => $t->notes, 'cash_entry_id' => $t->cash_entry_id,
            'cancelled' => $t->cancelled_at !== null, 'cancel_reason' => $t->cancel_reason,
            'recorder' => $t->recorder->name,
        ];
    }

    /**
     * @return array{0: list<string>, 1: list<list<string|int|null>>, 2: string}
     */
    private function exportData(Request $request): array
    {
        $f = $this->filters($request);
        $rows = [];
        $in = $out = 0;
        foreach ($this->query($f)->with('recorder:id,name')->orderBy('transaction_date')->orderBy('id')->limit(10000)->get() as $t) {
            $p = self::present($t);
            $active = ! $p['cancelled'];
            if ($active) {
                $t->kind === ZisTransaction::RECEIPT ? $in += $t->amount : $out += $t->amount;
            }
            $rows[] = [
                $t->transaction_date->format('d/m/Y'), $t->reference_no ?? '-', $p['category'],
                $p['party_name'].' ('.$p['party_type'].')', (string) $t->notes,
                $t->kind === ZisTransaction::RECEIPT ? $t->amount : null,
                $t->kind === ZisTransaction::DISTRIBUTION ? $t->amount : null,
                $active ? '' : 'Batal: '.$t->cancel_reason,
            ];
        }
        $unit = (string) Unit::query()->whereKey($f['unit'])->value('name');

        return [
            ['Tanggal', 'No. bukti', 'Kategori', 'Muzakki / mustahik', 'Keterangan', 'Diterima (Rp)', 'Disalurkan (Rp)', 'Status'],
            $rows,
            "{$unit} · {$f['range']->label} · Diterima ".Money::format($in).' · Disalurkan '.Money::format($out),
        ];
    }

    /**
     * @return array{range: PeriodRange, unit: int, kind: string|null, category: string|null, search: string}
     */
    private function filters(Request $request): array
    {
        $units = Unit::query()->where('is_active', true)->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $unit = $request->integer('unit');
        $kind = $request->string('kind')->toString();
        $category = $request->string('category')->toString();

        return [
            'range' => PeriodRange::fromRequest($request, 'this_year'),
            'unit' => in_array($unit, $units, true) ? $unit : ($units[0] ?? 0),
            'kind' => in_array($kind, [ZisTransaction::RECEIPT, ZisTransaction::DISTRIBUTION], true) ? $kind : null,
            'category' => isset(ZisTransaction::CATEGORIES[$category]) ? $category : null,
            'search' => trim($request->string('search')->toString()),
        ];
    }

    /**
     * @param  array{range: PeriodRange, unit: int, kind: string|null, category: string|null, search: string}  $f
     * @return Builder<ZisTransaction>
     */
    private function query(array $f): Builder
    {
        $range = $f['range'];

        return ZisTransaction::query()
            ->where('unit_id', $f['unit'])
            ->when($f['kind'] !== null, fn (Builder $q) => $q->where('kind', $f['kind']))
            ->when($f['category'] !== null, fn (Builder $q) => $q->where('category', $f['category']))
            ->when($range->start !== null, fn (Builder $q) => $q->where('transaction_date', '>=', $range->start?->toDateString()))
            ->when($range->end !== null, fn (Builder $q) => $q->where('transaction_date', '<', $range->end?->addDay()->toDateString()))
            ->when($f['search'] !== '', fn (Builder $q) => $q->where(fn (Builder $i) => $i->whereLike('party_name', "%{$f['search']}%")->orWhereLike('notes', "%{$f['search']}%")));
    }

    /**
     * @param  array<string, string>  $map
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $map): array
    {
        return array_map(fn (string $k, string $v): array => ['value' => $k, 'label' => $v], array_keys($map), $map);
    }
}
