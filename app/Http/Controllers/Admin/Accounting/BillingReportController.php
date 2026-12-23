<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\LedgerAccount;
use App\Models\Unit;
use App\Services\Accounting\ManualJournalCashService;
use App\Services\Reports\ReportExportService;
use App\Support\AppTimezone;
use App\Support\Money;
use App\Support\PeriodRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Laporan > Proyeksi Pemasukan, Tunggakan (piutang), dan Arus Kas. Hanya baca; `?export=pdf|excel`.
 *
 * @phpstan-import-type Flow from ManualJournalCashService
 */
class BillingReportController extends Controller
{
    private const array OPEN = [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value];

    public function __construct(
        private readonly ReportExportService $exports,
        private readonly ManualJournalCashService $manualCash,
    ) {}

    // ── Tunggakan / piutang ──────────────────────────────────────────────

    public function arrears(Request $request): mixed
    {
        $f = $this->billingFilters($request);
        $dueUntil = $request->string('due_until')->toString();
        $dueUntil = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueUntil) === 1 ? $dueUntil : CarbonImmutable::now(AppTimezone::name())->toDateString();

        $invoices = $this->invoiceQuery($f)->whereIn('status', self::OPEN)->whereDate('due_date', '<=', $dueUntil)
            ->with(['student:id,nis,name,unit_id', 'student.unit:id,code', 'feeType:id,name'])
            ->orderBy('due_date')->orderBy('id')->limit(5000)->get();
        $classes = $this->classesFor(array_values(array_unique(array_map(fn (Invoice $i): int => $i->student_id, $invoices->all()))));

        $rows = array_values($invoices->map(fn (Invoice $i): array => [
            'id' => $i->id, 'student_id' => $i->student_id, 'nis' => $i->student->nis, 'name' => $i->student->name,
            'classroom' => $classes[$i->student_id] ?? '-', 'unit' => $i->student->unit->code, 'description' => $i->description,
            'fee_type' => $i->feeType->name, 'due_date' => $i->due_date->toDateString(), 'remaining' => $i->remaining(),
        ])->all());
        $total = array_sum(array_column($rows, 'remaining'));
        $unitName = CashAccountController::unitLabel($f['unit']);
        $unitConsolidation = $f['unit'] === null ? $this->arrearsConsolidation($rows) : null;

        if ($format = $this->exportFormat($request)) {
            $table = [];
            foreach ($rows as $n => $r) {
                $table[] = [(string) ($n + 1), $r['nis'], $r['name'], $r['classroom'], $r['unit'], $r['description'], CarbonImmutable::parse($r['due_date'])->format('d/m/Y'), $r['remaining']];
            }
            $table[] = ['', '', 'JUMLAH', '', '', '', '', $total];

            return $this->export($format, 'rekap-piutang', 'Rekap Piutang & Tunggakan', "{$unitName} · Jatuh tempo s.d. ".CarbonImmutable::parse($dueUntil)->format('d/m/Y').' · '.count($rows).' tagihan · '.Money::format($total),
                ['No', 'NIS', 'Nama siswa', 'Rombel', 'Unit', 'Uraian tagihan', 'Jatuh tempo', 'Sisa piutang (Rp)'], $table);
        }

        return Inertia::render('admin/reports/arrears', [
            'rows' => $rows,
            'unitConsolidation' => $unitConsolidation,
            'summary' => ['count' => count($rows), 'students' => count(array_unique(array_column($rows, 'student_id'))), 'total' => $total],
            'filters' => [...$this->filterProps($f), 'due_until' => $dueUntil],
            ...$this->billingOptions($f['unit']),
        ]);
    }

    // ── Proyeksi pemasukan ───────────────────────────────────────────────

    public function projection(Request $request): mixed
    {
        $f = $this->billingFilters($request);
        $range = PeriodRange::fromRequest($request, 'this_month');
        $withArrears = $request->boolean('with_arrears');
        $start = $range->start?->toDateString();
        // Proyeksi melihat ke depan: "bulan/tahun ini" mencakup sampai akhir periode, bukan s.d. hari ini,
        // agar tagihan yang jatuh tempo setelah hari ini ikut terhitung.
        $periodEnd = match ($range->period) {
            'this_month' => $range->end?->endOfMonth(),
            'this_year' => $range->end?->endOfYear(),
            'this_week' => $range->end?->endOfWeek(CarbonImmutable::SUNDAY),
            default => $range->end,
        };
        $end = $periodEnd?->addDay()->toDateString();

        $current = $this->invoiceQuery($f)->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->when($start !== null, fn (Builder $q) => $q->where('due_date', '>=', $start))
            ->when($end !== null, fn (Builder $q) => $q->where('due_date', '<', $end))
            ->with(['feeType:id,name,category', 'student:id,unit_id'])->get();
        $arrears = ! $withArrears || $start === null ? collect() : $this->invoiceQuery($f)->whereIn('status', self::OPEN)
            ->where('due_date', '<', $start)->with(['feeType:id,name,category', 'student:id,unit_id'])->get();

        $byFee = [];
        foreach ([['current', $current], ['arrears', $arrears]] as [$kind, $list]) {
            foreach ($list as $i) {
                $key = $i->fee_type_id;
                $byFee[$key] ??= ['fee_type' => $i->feeType->name, 'category' => $i->feeType->category, 'students' => [], 'arrears' => 0, 'current' => 0, 'paid' => 0];
                $byFee[$key]['students'][$i->student_id] = true;
                $billed = max(0, $i->amount - $i->adjustment_total);
                if ($kind === 'current') {
                    $byFee[$key]['current'] += $billed;
                    $byFee[$key]['paid'] += $i->paid_total;
                } else {
                    // Tunggakan lalu dihitung sebesar sisanya; yang sudah dibayar sebelum periode bukan target periode ini.
                    $byFee[$key]['arrears'] += $i->remaining();
                }
            }
        }
        $rows = array_values(array_map(function (array $r): array {
            $target = $r['arrears'] + $r['current'];

            return [
                'fee_type' => $r['fee_type'], 'category' => $r['category'], 'students' => count($r['students']),
                'arrears' => $r['arrears'], 'current' => $r['current'], 'target' => $target, 'paid' => $r['paid'],
                'remaining' => max(0, $target - $r['paid']), 'achievement' => $target > 0 ? (int) round($r['paid'] / $target * 100) : null,
            ];
        }, $byFee));
        usort($rows, fn (array $a, array $b): int => $b['target'] <=> $a['target']);
        $unitName = CashAccountController::unitLabel($f['unit']);
        $unitConsolidation = $f['unit'] === null ? $this->projectionConsolidation($current, $arrears) : null;

        if ($format = $this->exportFormat($request)) {
            $table = array_map(fn (array $r): array => [$r['fee_type'], $r['students'], $r['arrears'], $r['current'], $r['target'], $r['paid'], $r['remaining'], $r['achievement'] === null ? '-' : $r['achievement'].'%'], $rows);
            $sum = fn (string $k): int => array_sum(array_column($rows, $k));
            $table[] = ['JUMLAH', null, $sum('arrears'), $sum('current'), $sum('target'), $sum('paid'), $sum('remaining'), $sum('target') > 0 ? round($sum('paid') / $sum('target') * 100).'%' : '-'];

            return $this->export($format, 'potensi-pemasukan', 'Potensi & Realisasi Pemasukan', "{$unitName} · ".$range->label.($withArrears ? ' · termasuk tunggakan lalu' : ' · murni tagihan periode ini'),
                ['Pos biaya', 'Siswa', 'Tunggakan lalu (Rp)', 'Tagihan berjalan (Rp)', 'Total target (Rp)', 'Realisasi (Rp)', 'Sisa piutang (Rp)', 'Capaian'], $table);
        }

        return Inertia::render('admin/reports/projection', [
            'rows' => $rows,
            'unitConsolidation' => $unitConsolidation,
            'filters' => [...$range->toFilters(), ...$this->filterProps($f), 'with_arrears' => $withArrears],
            'periodLabel' => $range->label,
            'periodOptions' => PeriodRange::options(),
            ...$this->billingOptions($f['unit']),
        ]);
    }

    // ── Arus kas ─────────────────────────────────────────────────────────

    public function cashflow(Request $request): mixed
    {
        $range = PeriodRange::fromRequest($request, 'this_month');
        $unitId = $request->integer('unit') ?: null;
        $start = $range->start?->toDateString();
        $end = $range->end?->addDay()->toDateString();
        $scoped = fn () => CashEntry::query()->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId));

        $opening = $start === null ? 0 : (int) $scoped()->where('entry_date', '<', $start)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0) AS v")->value('v');
        // Jurnal manual yang menyentuh rekening kas (ADR-084).
        $manualFlows = $this->manualCash->flows($unitId, null, $range->end ?? CarbonImmutable::now(AppTimezone::name()));
        $manualPeriod = [];
        foreach ($manualFlows as $flow) {
            if ($start !== null && $flow['date'] < $start) {
                $opening += $flow['in'] - $flow['out'];
            } else {
                $manualPeriod[] = $flow;
            }
        }
        $period = $scoped()->when($start !== null, fn (Builder $q) => $q->where('entry_date', '>=', $start))
            ->when($end !== null, fn (Builder $q) => $q->where('entry_date', '<', $end))
            ->groupBy('cash_account_id', 'direction')->selectRaw('cash_account_id, direction, SUM(amount) AS total')->get();
        $accounts = CashAccount::query()->whereIn('id', $period->pluck('cash_account_id')->unique())->with('unit:id,code')->get()->keyBy('id');

        // Per pos: pendapatan = masuk − koreksinya; pengeluaran = keluar − koreksinya.
        $net = [];
        foreach ($period as $row) {
            $id = (int) $row->getAttribute('cash_account_id');
            $sign = $row->getAttribute('direction') === CashAccount::IN ? 1 : -1;
            $net[$id] = ($net[$id] ?? 0) + $sign * (int) $row->getAttribute('total');
        }
        $inflows = $outflows = [];
        foreach ($net as $id => $value) {
            $a = $accounts[$id];
            $label = $a->label().($unitId === null ? ' ('.$a->unit->code.')' : '');
            if ($a->direction === CashAccount::IN) {
                $inflows[] = ['account' => $label, 'amount' => $value];
            } else {
                $outflows[] = ['account' => $label, 'amount' => -$value];
            }
        }
        [$manualIn, $manualOut] = $this->manualCashLines($manualPeriod, $unitId === null);
        $inflows = [...$inflows, ...$manualIn];
        $outflows = [...$outflows, ...$manualOut];
        usort($inflows, fn (array $x, array $y): int => $y['amount'] <=> $x['amount']);
        usort($outflows, fn (array $x, array $y): int => $y['amount'] <=> $x['amount']);
        $in = array_sum(array_column($inflows, 'amount'));
        $out = array_sum(array_column($outflows, 'amount'));
        $unitName = $unitId === null ? 'Semua unit' : (string) Unit::query()->whereKey($unitId)->value('name');
        $unitConsolidation = $unitId === null ? $this->cashflowConsolidation($start, $end, $manualPeriod) : null;

        if ($format = $this->exportFormat($request)) {
            $table = [['I. ARUS KAS MASUK', null]];
            foreach ($inflows as $r) {
                $table[] = ['   '.$r['account'], $r['amount']];
            }
            $table[] = ['Total penerimaan kas', $in];
            $table[] = ['II. ARUS KAS KELUAR', null];
            foreach ($outflows as $r) {
                $table[] = ['   '.$r['account'], $r['amount']];
            }
            $table[] = ['Total pengeluaran kas', $out];
            $table[] = ['Kenaikan / (penurunan) bersih kas', $in - $out];
            $table[] = ['Saldo kas awal periode', $opening];
            $table[] = ['SALDO AKHIR KAS', $opening + $in - $out];

            return $this->export($format, 'arus-kas', 'Laporan Arus Kas', "{$unitName} · {$range->label}", ['Uraian', 'Jumlah (Rp)'], $table);
        }

        // Arus kas per bulan pada tahun akhir periode (grafik kolom), dari Buku Kas Umum.
        $year = ($range->end ?? CarbonImmutable::now(AppTimezone::name()))->year;
        $monthly = array_fill(1, 12, ['in' => 0, 'out' => 0]);
        $scoped()->where('entry_date', '>=', "{$year}-01-01")->where('entry_date', '<', ($year + 1).'-01-01')
            ->get(['entry_date', 'direction', 'amount'])
            ->each(function (CashEntry $e) use (&$monthly): void {
                $monthly[$e->entry_date->month][$e->direction] += $e->amount;
            });
        $yearStart = CarbonImmutable::parse("{$year}-01-01", AppTimezone::name());
        foreach ($this->manualCash->flows($unitId, $yearStart, $yearStart->endOfYear()) as $flow) {
            $month = (int) substr($flow['date'], 5, 2);
            $monthly[$month]['in'] += $flow['in'];
            $monthly[$month]['out'] += $flow['out'];
        }

        return Inertia::render('admin/reports/cashflow', [
            'monthly' => array_map(fn (int $m, array $v): array => [
                'label' => CarbonImmutable::create(2000, $m, 1)->translatedFormat('M'), 'values' => $v,
            ], array_keys($monthly), $monthly),
            'monthlyYear' => $year,
            'inflows' => $inflows, 'outflows' => $outflows,
            'unitConsolidation' => $unitConsolidation,
            'summary' => ['opening' => $opening, 'in' => $in, 'out' => $out, 'closing' => $opening + $in - $out],
            'filters' => [...$range->toFilters(), 'unit' => $unitId],
            'periodLabel' => $range->label,
            'periodOptions' => PeriodRange::options(),
            'unitOptions' => CashAccountController::unitOptions(),
        ]);
    }

    // ── Bantuan ──────────────────────────────────────────────────────────

    /**
     * Arus kas dari jurnal manual per akun lawan.
     *
     * @param  list<Flow>  $flows
     * @return array{0: list<array{account: string, amount: int}>, 1: list<array{account: string, amount: int}>}
     */
    private function manualCashLines(array $flows, bool $withUnit): array
    {
        $totals = ['in' => [], 'out' => []];
        foreach ($flows as $flow) {
            foreach ($flow['items'] as $item) {
                $totals[$item['side']][$item['account_id']] = ($totals[$item['side']][$item['account_id']] ?? 0) + $item['amount'];
            }
        }
        $accounts = LedgerAccount::query()->whereIn('id', [...array_keys($totals['in']), ...array_keys($totals['out'])])->with('unit:id,code')->get()->keyBy('id');
        $present = function (array $rows) use ($accounts, $withUnit): array {
            $lines = [];
            foreach (array_filter($rows) as $id => $amount) {
                $a = $accounts[$id];
                $lines[] = ['account' => $a->label().($withUnit ? ' ('.$a->unit->code.')' : '').' · jurnal manual', 'amount' => $amount];
            }

            return $lines;
        };

        return [$present($totals['in']), $present($totals['out'])];
    }

    /**
     * @return array{unit: int|null, classroom: int|null, fee_type: int|null, search: string}
     */
    private function billingFilters(Request $request): array
    {
        return [
            'unit' => $request->integer('unit') ?: null,
            'classroom' => $request->integer('classroom') ?: null,
            'fee_type' => $request->integer('fee_type') ?: null,
            'search' => trim($request->string('search')->toString()),
        ];
    }

    /**
     * @param  array{unit: int|null, classroom: int|null, fee_type: int|null, search: string}  $f
     * @return array<string, mixed>
     */
    private function filterProps(array $f): array
    {
        return $f;
    }

    /**
     * @param  array{unit: int|null, classroom: int|null, fee_type: int|null, search: string}  $f
     * @return Builder<Invoice>
     */
    private function invoiceQuery(array $f): Builder
    {
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');

        return Invoice::query()
            ->when($f['fee_type'] !== null, fn (Builder $q) => $q->where('fee_type_id', $f['fee_type']))
            ->when($f['unit'] !== null, fn (Builder $q) => $q->whereHas('student', fn (Builder $s) => $s->where('unit_id', $f['unit'])))
            ->when($f['classroom'] !== null, fn (Builder $q) => $q->whereIn('student_id',
                Enrollment::query()->select('student_id')->where('classroom_id', $f['classroom'])->when($yearId !== null, fn (Builder $e) => $e->where('academic_year_id', $yearId))))
            ->when($f['search'] !== '', fn (Builder $q) => $q->where(fn (Builder $i) => $i->whereLike('description', "%{$f['search']}%")
                ->orWhereHas('student', fn (Builder $s) => $s->whereLike('name', "%{$f['search']}%")->orWhereLike('nis', "%{$f['search']}%"))));
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, string>
     */
    private function classesFor(array $studentIds): array
    {
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');
        if ($yearId === null || $studentIds === []) {
            return [];
        }

        return Enrollment::query()->with('classroom:id,name')->where('academic_year_id', $yearId)->whereIn('student_id', $studentIds)->get()
            ->mapWithKeys(fn (Enrollment $e): array => [$e->student_id => $e->classroom->name])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function billingOptions(?int $unitId): array
    {
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');

        return [
            'unitOptions' => CashAccountController::unitOptions(),
            'classroomOptions' => $yearId === null ? [] : Classroom::query()->where('academic_year_id', $yearId)
                ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))->orderBy('name')->get(['id', 'name'])
                ->map(fn (Classroom $c): array => ['value' => (string) $c->id, 'label' => $c->name])->values()->all(),
            'feeTypeOptions' => FeeType::query()->when($unitId !== null, fn (Builder $q) => $q->where(fn (Builder $i) => $i->whereNull('unit_id')->orWhere('unit_id', $unitId)))
                ->orderBy('name')->get(['id', 'name'])->map(fn (FeeType $t): array => ['value' => (string) $t->id, 'label' => $t->name])->values()->all(),
        ];
    }

    private function exportFormat(Request $request): ?string
    {
        $f = $request->string('export')->toString();

        return in_array($f, ['pdf', 'excel'], true) ? $f : null;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     */
    private function export(string $format, string $file, string $title, string $subtitle, array $headers, array $rows): HttpResponse
    {
        return $format === 'pdf'
            ? $this->exports->toPdfResponse("{$file}.pdf", $title, $subtitle, $headers, $rows)
            : $this->exports->toXlsxResponse("{$file}.xlsx", $headers, $rows);
    }

    /**
     * @param  list<array{unit: string, remaining: int}>  $rows
     * @return array{columns: list<string>, rows: list<array{label: string, values: array<string, int>, is_money: bool}>}
     */
    private function arrearsConsolidation(array $rows): array
    {
        $codes = Unit::query()->where('is_active', true)->orderBy('code')->pluck('code')->map(static fn (mixed $c): string => (string) $c)->values()->all();
        $counts = array_fill_keys($codes, 0);
        $amounts = array_fill_keys($codes, 0);
        foreach ($rows as $r) {
            $code = $r['unit'];
            if (array_key_exists($code, $counts)) {
                $counts[$code]++;
                $amounts[$code] += $r['remaining'];
            }
        }
        $counts['Total'] = array_sum($counts);
        $amounts['Total'] = array_sum($amounts);

        return [
            'columns' => [...$codes, 'Total'],
            'rows' => [
                ['label' => 'Jumlah tagihan menunggak', 'values' => $counts, 'is_money' => false],
                ['label' => 'Total sisa piutang', 'values' => $amounts, 'is_money' => true],
            ],
        ];
    }

    /**
     * @param  Collection<int, Invoice>  $current
     * @param  Collection<int, Invoice>  $arrears
     * @return array{columns: list<string>, rows: list<array{label: string, values: array<string, int>, is_money: bool}>}
     */
    private function projectionConsolidation($current, $arrears): array
    {
        $units = Unit::query()->where('is_active', true)->orderBy('code')->get(['id', 'code']);
        $codeById = $units->pluck('code', 'id')->all();
        $codes = $units->pluck('code')->map(static fn (mixed $c): string => (string) $c)->values()->all();
        $target = array_fill_keys($codes, 0);
        $paid = array_fill_keys($codes, 0);
        $remaining = array_fill_keys($codes, 0);

        foreach ($current as $i) {
            $code = $codeById[$i->student->unit_id] ?? null;
            if ($code === null) {
                continue;
            }
            $billed = max(0, $i->amount - $i->adjustment_total);
            $target[$code] += $billed;
            $paid[$code] += $i->paid_total;
        }
        foreach ($arrears as $i) {
            $code = $codeById[$i->student->unit_id] ?? null;
            if ($code !== null) {
                $target[$code] += $i->remaining();
            }
        }
        foreach ($codes as $code) {
            $remaining[$code] = max(0, $target[$code] - $paid[$code]);
        }

        $target['Total'] = array_sum($target);
        $paid['Total'] = array_sum($paid);
        $remaining['Total'] = array_sum($remaining);

        return [
            'columns' => [...$codes, 'Total'],
            'rows' => [
                ['label' => 'Total target', 'values' => $target, 'is_money' => true],
                ['label' => 'Realisasi', 'values' => $paid, 'is_money' => true],
                ['label' => 'Sisa piutang', 'values' => $remaining, 'is_money' => true],
            ],
        ];
    }

    /**
     * @param  list<Flow>  $manualPeriod
     * @return array{columns: list<string>, rows: list<array{label: string, values: array<string, int>, is_money: bool}>}
     */
    private function cashflowConsolidation(?string $start, ?string $end, array $manualPeriod): array
    {
        $units = Unit::query()->where('is_active', true)->orderBy('code')->get(['id', 'code']);
        $codeById = $units->pluck('code', 'id')->all();
        $codes = $units->pluck('code')->map(static fn (mixed $c): string => (string) $c)->values()->all();
        $in = array_fill_keys($codes, 0);
        $out = array_fill_keys($codes, 0);
        $net = array_fill_keys($codes, 0);

        $rows = CashEntry::query()
            ->when($start !== null, fn (Builder $q) => $q->where('entry_date', '>=', $start))
            ->when($end !== null, fn (Builder $q) => $q->where('entry_date', '<', $end))
            ->groupBy('unit_id', 'direction')
            ->selectRaw('unit_id, direction, SUM(amount) AS total')
            ->get();

        foreach ($rows as $row) {
            $code = $codeById[(int) $row->getAttribute('unit_id')] ?? null;
            if ($code === null) {
                continue;
            }
            $amt = (int) $row->getAttribute('total');
            if ($row->getAttribute('direction') === CashAccount::IN) {
                $in[$code] += $amt;
            } else {
                $out[$code] += $amt;
            }
        }
        foreach ($manualPeriod as $flow) {
            $code = $codeById[$flow['unit_id']] ?? null;
            if ($code !== null) {
                $in[$code] += $flow['in'];
                $out[$code] += $flow['out'];
            }
        }
        foreach ($codes as $code) {
            $net[$code] = $in[$code] - $out[$code];
        }

        $in['Total'] = array_sum($in);
        $out['Total'] = array_sum($out);
        $net['Total'] = array_sum($net);

        return [
            'columns' => [...$codes, 'Total'],
            'rows' => [
                ['label' => 'Arus kas masuk', 'values' => $in, 'is_money' => true],
                ['label' => 'Arus kas keluar', 'values' => $out, 'is_money' => true],
                ['label' => 'Kenaikan / (penurunan) bersih', 'values' => $net, 'is_money' => true],
            ],
        ];
    }
}
