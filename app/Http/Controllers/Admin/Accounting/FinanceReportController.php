<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\BosActivity;
use App\Models\BosExpense;
use App\Models\BosTranche;
use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\PayrollSlip;
use App\Models\StaffAttendance;
use App\Models\Unit;
use App\Models\ZisTransaction;
use App\Services\Accounting\BosSpjQuery;
use App\Services\Reports\ReportExportService;
use App\Support\AppTimezone;
use App\Support\PeriodRange;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Laporan > Kas BOS, Kas ZIS, Rekap Penggajian (ADR-030). Hanya baca; angka diambil dari tabel
 * menu masing-masing dan Buku Kas Umum, jadi selalu sama dengan halaman kerjanya.
 * `?export=pdf|excel` mengunduh isi yang sama.
 */
class FinanceReportController extends Controller
{
    public function __construct(private readonly ReportExportService $exports) {}

    // ── Kas BOS ──────────────────────────────────────────────────────────

    public function bos(Request $request, BosSpjQuery $spjQuery): mixed
    {
        $year = $this->year($request);
        $unitId = $request->integer('unit') ?: null;
        $unitName = CashAccountController::unitLabel($unitId);
        [$spjPeriod, $spjFrom, $spjTo, $spjLabel] = $this->spjPeriod($request, $year);
        $spjSearch = trim($request->string('search')->toString());
        $spj = $spjQuery->rows(['year' => $year, 'unit' => $unitId, 'from' => $spjFrom, 'to' => $spjTo, 'search' => $spjSearch]);
        if ($request->string('export')->toString() === 'spj') {
            return $this->exports->toPdfResponse("spj-k7-bos-{$year}.pdf", 'SPJ Belanja Dana BOS (Format K7)', "{$unitName} · {$spjLabel}",
                BosSpjQuery::EXPORT_HEADERS, $spjQuery->exportRows($spj));
        }
        $units = $this->units()->when($unitId !== null, fn (Collection $c) => $c->where('id', $unitId));
        $start = CarbonImmutable::create($year, 1, 1)->toDateString();
        $end = CarbonImmutable::create($year + 1, 1, 1)->toDateString();
        $funds = CashAccount::query()->where('system_key', CashAccount::SYSTEM_BOS_INCOME)->pluck('id', 'unit_id');

        $rows = [];
        foreach ($units as $unit) {
            $fund = $funds[$unit->id] ?? null;
            $opening = $fund === null ? 0 : (int) CashEntry::query()->where('funding_account_id', $fund)->where('entry_date', '<', $start)->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0) AS v")->value('v');
            $inYear = $fund === null ? collect() : CashEntry::query()->where('funding_account_id', $fund)->where('entry_date', '>=', $start)->where('entry_date', '<', $end)->get(['direction', 'amount']);
            $in = (int) $inYear->where('direction', 'in')->sum('amount');
            $out = (int) $inYear->where('direction', 'out')->sum('amount');

            $tranches = BosTranche::query()->where('unit_id', $unit->id)->where('fiscal_year', $year)->whereNull('cancelled_at')->orderBy('received_date')->get();
            $budgets = BosActivity::query()->whereIn('bos_tranche_id', $tranches->pluck('id'))->groupBy('bos_tranche_id')->selectRaw('bos_tranche_id, SUM(budget) AS t')->pluck('t', 'bos_tranche_id');
            $spent = BosExpense::query()->join('bos_activities', 'bos_activities.id', '=', 'bos_expenses.bos_activity_id')
                ->whereIn('bos_activities.bos_tranche_id', $tranches->pluck('id'))->whereNull('bos_expenses.cancelled_at')
                ->groupBy('bos_activities.bos_tranche_id')->selectRaw('bos_activities.bos_tranche_id AS tid, SUM(bos_expenses.amount) AS t')->pluck('t', 'tid');

            if ($tranches->isEmpty() && $opening === 0 && $in === 0 && $out === 0) {
                continue;
            }
            $budget = (int) $budgets->sum();
            $rows[] = [
                'unit' => $unit->name, 'opening' => $opening, 'in' => $in, 'out' => $out, 'closing' => $opening + $in - $out,
                'budget' => $budget, 'absorption' => $budget > 0 ? (int) round($out / $budget * 100) : null,
                'tranches' => $tranches->map(fn (BosTranche $t): array => [
                    'name' => $t->name, 'received_date' => $t->received_date->toDateString(), 'amount' => $t->amount,
                    'budget' => (int) ($budgets[$t->id] ?? 0), 'spent' => (int) ($spent[$t->id] ?? 0),
                ])->values()->all(),
            ];
        }

        if ($format = $this->exportFormat($request)) {
            $table = [];
            foreach ($rows as $r) {
                $table[] = [$r['unit'], 'Ringkasan tahun', $r['opening'], $r['in'], $r['budget'], $r['out'], $r['closing']];
                foreach ($r['tranches'] as $t) {
                    $table[] = ['', $t['name'].' ('.CarbonImmutable::parse($t['received_date'])->format('d/m/Y').')', null, $t['amount'], $t['budget'], $t['spent'], $t['amount'] - $t['spent']];
                }
            }

            return $this->export($format, "laporan-kas-bos-{$year}", 'Laporan Kas Dana BOS', "{$unitName} · Tahun anggaran {$year}",
                ['Unit', 'Uraian', 'Saldo awal (Rp)', 'Diterima (Rp)', 'Pagu RKAS (Rp)', 'Dibelanjakan (Rp)', 'Saldo (Rp)'], $table);
        }

        return Inertia::render('admin/reports/finance-bos', [
            'rows' => $rows,
            'year' => $year,
            'unit' => $unitId,
            'unitOptions' => CashAccountController::unitOptions(),
            'spj' => $spj,
            'spjFilters' => ['period' => $spjPeriod, 'search' => $spjSearch],
            'spjPeriodOptions' => $this->spjPeriodOptions(),
            'yearOptions' => $this->yearOptions(BosTranche::query()->distinct()->pluck('fiscal_year')),
        ]);
    }

    // ── Kas ZIS ──────────────────────────────────────────────────────────

    public function zis(Request $request): mixed
    {
        $range = PeriodRange::fromRequest($request, 'this_year');
        $unitId = $request->integer('unit') ?: null;
        $start = $range->start?->toDateString();
        $end = $range->end?->addDay()->toDateString();

        $categories = [];
        foreach (ZisTransaction::CATEGORIES as $key => $label) {
            $fundIds = CashAccount::query()->where('system_key', ZisTransaction::systemKey($key))
                ->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))->pluck('id');
            $base = fn () => CashEntry::query()->whereIn('funding_account_id', $fundIds);
            $signed = "COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0)";
            $opening = $start === null ? 0 : (int) $base()->where('entry_date', '<', $start)->selectRaw("{$signed} AS v")->value('v');
            $period = $base()->when($start !== null, fn ($q) => $q->where('entry_date', '>=', $start))
                ->when($end !== null, fn ($q) => $q->where('entry_date', '<', $end))->get(['direction', 'amount']);
            $in = (int) $period->where('direction', 'in')->sum('amount');
            $out = (int) $period->where('direction', 'out')->sum('amount');
            $categories[] = ['key' => $key, 'label' => $label, 'opening' => $opening, 'in' => $in, 'out' => $out, 'closing' => $opening + $in - $out];
        }

        $trx = ZisTransaction::query()->whereNull('cancelled_at')
            ->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
            ->when($start !== null, fn ($q) => $q->where('transaction_date', '>=', $start))
            ->when($end !== null, fn ($q) => $q->where('transaction_date', '<', $end))
            ->get(['kind', 'party_type', 'amount']);
        $recipients = $trx->where('kind', ZisTransaction::DISTRIBUTION)->groupBy('party_type')
            ->map(fn (Collection $g, string $type): array => ['label' => ZisTransaction::RECIPIENT_TYPES[$type] ?? $type, 'count' => $g->count(), 'amount' => (int) $g->sum('amount')])
            ->sortByDesc('amount')->values()->all();
        $donors = $trx->where('kind', ZisTransaction::RECEIPT)->groupBy('party_type')
            ->map(fn (Collection $g, string $type): array => ['label' => ZisTransaction::DONOR_TYPES[$type] ?? $type, 'count' => $g->count(), 'amount' => (int) $g->sum('amount')])
            ->sortByDesc('amount')->values()->all();

        $category = $request->string('category')->toString();
        $category = isset(ZisTransaction::CATEGORIES[$category]) ? $category : null;
        $search = trim($request->string('search')->toString());
        $mutations = ZisTransaction::query()->whereNull('cancelled_at')
            ->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
            ->when($category !== null, fn ($q) => $q->where('category', $category))
            ->when($start !== null, fn ($q) => $q->where('transaction_date', '>=', $start))
            ->when($end !== null, fn ($q) => $q->where('transaction_date', '<', $end))
            ->when($search !== '', fn ($q) => $q->where(fn ($i) => $i->whereLike('party_name', "%{$search}%")->orWhereLike('notes', "%{$search}%")))
            ->orderBy('transaction_date')->orderBy('id')->limit(2000)->get()
            ->map(fn (ZisTransaction $t): array => [
                'id' => $t->id, 'date' => $t->transaction_date->toDateString(), 'kind' => $t->kind,
                'category' => ZisTransaction::CATEGORIES[$t->category] ?? $t->category, 'party' => $t->party_name,
                'party_type' => ($t->kind === ZisTransaction::RECEIPT ? ZisTransaction::DONOR_TYPES : ZisTransaction::RECIPIENT_TYPES)[$t->party_type] ?? $t->party_type,
                'notes' => $t->notes, 'amount' => $t->amount,
            ])->values()->all();

        $unitName = $unitId === null ? 'Semua unit' : (string) Unit::query()->whereKey($unitId)->value('name');
        if ($request->string('export')->toString() === 'mutasi') {
            $table = [];
            $no = 0;
            foreach ($mutations as $m) {
                $in = $m['kind'] === ZisTransaction::RECEIPT;
                $table[] = [(string) ++$no, CarbonImmutable::parse($m['date'])->format('d/m/Y'), $in ? $m['party'].' ('.$m['party_type'].')' : '', $m['category'],
                    $in ? $m['amount'] : null, $in ? '' : $m['party'].' ('.$m['party_type'].')', (string) $m['notes'], $in ? null : $m['amount']];
            }

            return $this->exports->toPdfResponse('mutasi-zis.pdf', 'Mutasi Kas ZIS', "{$unitName} · {$range->label}",
                ['No', 'Tanggal', 'Muzakki / donatur', 'Kategori', 'Masuk (Rp)', 'Mustahik penerima', 'Uraian / keperluan', 'Bantuan (Rp)'], $table);
        }
        if ($format = $this->exportFormat($request)) {
            $table = array_map(fn (array $c): array => [$c['label'], $c['opening'], $c['in'], $c['out'], $c['closing']], $categories);
            $table[] = ['JUMLAH', array_sum(array_column($categories, 'opening')), array_sum(array_column($categories, 'in')), array_sum(array_column($categories, 'out')), array_sum(array_column($categories, 'closing'))];
            $table[] = ['', null, null, null, null];
            foreach ($recipients as $r) {
                $table[] = ['Disalurkan ke '.$r['label'].' ('.$r['count'].'×)', null, null, $r['amount'], null];
            }

            return $this->export($format, 'laporan-kas-zis', 'Laporan Kas ZIS', "{$unitName} · {$range->label}",
                ['Kategori', 'Saldo awal (Rp)', 'Diterima (Rp)', 'Disalurkan (Rp)', 'Saldo akhir (Rp)'], $table);
        }

        $unitConsolidation = $unitId === null ? $this->zisConsolidation($start, $end) : null;

        return Inertia::render('admin/reports/finance-zis', [
            'categories' => $categories,
            'unitConsolidation' => $unitConsolidation,
            'recipients' => $recipients,
            'donors' => $donors,
            'mutations' => $mutations,
            'categoryOptions' => array_map(fn (string $k, string $v): array => ['value' => $k, 'label' => $v], array_keys(ZisTransaction::CATEGORIES), ZisTransaction::CATEGORIES),
            'filters' => [...$range->toFilters(), 'unit' => $unitId, 'category' => $category, 'search' => $search],
            'periodLabel' => $range->label,
            'periodOptions' => PeriodRange::options(),
            'unitOptions' => CashAccountController::unitOptions(),
        ]);
    }

    // ── Rekap Penggajian ─────────────────────────────────────────────────

    public function payroll(Request $request): mixed
    {
        $year = $this->year($request);
        $unitId = $request->integer('unit') ?: null;
        $slips = PayrollSlip::query()->with('staff.user:id,name')->where('status', '!=', PayrollSlip::CANCELLED)
            ->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
            ->whereYear('period', (string) $year)->get();

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $inMonth = $slips->filter(fn (PayrollSlip $s): bool => $s->period->month === $m);
            $months[] = [
                'month' => CarbonImmutable::create($year, $m, 1)->translatedFormat('F'),
                'count' => $inMonth->count(),
                'gross' => $inMonth->sum(fn (PayrollSlip $s): int => $s->gross()),
                'deductions' => $inMonth->sum(fn (PayrollSlip $s): int => $s->deductions()),
                'net' => $inMonth->sum(fn (PayrollSlip $s): int => $s->net()),
                'paid' => $inMonth->where('status', PayrollSlip::PAID)->sum(fn (PayrollSlip $s): int => $s->net()),
            ];
        }
        $staff = $slips->groupBy('staff_profile_id')->map(fn (Collection $g): array => [
            'name' => $g->first()->staff->user->name, 'position' => $g->first()->staff->position, 'months' => $g->count(),
            'teaching_hours' => (int) $g->sum('teaching_hours'),
            'gross' => $g->sum(fn (PayrollSlip $s): int => $s->gross()), 'deductions' => $g->sum(fn (PayrollSlip $s): int => $s->deductions()),
            'net' => $g->sum(fn (PayrollSlip $s): int => $s->net()),
        ])->sortBy('name')->values()->all();

        // Tampilan satu bulan (seperti laporan kinerja & payroll aplikasi lama): per slip + jumlah terlambat.
        $month = $request->integer('month');
        $month = $month >= 1 && $month <= 12 ? $month : null;
        $monthSlips = [];
        if ($month !== null) {
            $inMonth = $slips->filter(fn (PayrollSlip $s): bool => $s->period->month === $month)->sortBy(fn (PayrollSlip $s): string => $s->staff->user->name);
            $late = StaffAttendance::query()->where('status', 'late')
                ->whereIn('user_id', $inMonth->map(fn (PayrollSlip $s): int => $s->staff->user_id)->all())
                ->whereYear('work_date', (string) $year)->whereMonth('work_date', (string) $month)
                ->groupBy('user_id')->selectRaw('user_id, COUNT(*) AS c')->pluck('c', 'user_id');
            $monthSlips = array_values($inMonth->map(fn (PayrollSlip $s): array => [
                'id' => $s->id, 'name' => $s->staff->user->name, 'position' => $s->staff->position,
                'base_salary' => $s->base_salary, 'allowance' => $s->allowance, 'teaching_pay' => $s->teachingPay(), 'bonus' => $s->bonus,
                'late' => (int) ($late[$s->staff->user_id] ?? 0), 'deductions' => $s->deductions(), 'net' => $s->net(),
                'status' => $s->status, 'paid_date' => $s->paid_date?->toDateString(),
            ])->all());
        }

        $unitName = $unitId === null ? 'Semua unit' : (string) Unit::query()->whereKey($unitId)->value('name');
        if ($month !== null && $this->exportFormat($request) !== null) {
            $label = CarbonImmutable::create($year, $month, 1)->translatedFormat('F Y');
            $table = [];
            $no = 0;
            foreach ($monthSlips as $r) {
                $table[] = [(string) ++$no, $r['name'], (string) $r['position'], $r['base_salary'], $r['allowance'], $r['teaching_pay'] + $r['bonus'], $r['late'], $r['deductions'], $r['net'], $r['status'] === PayrollSlip::PAID ? 'Dibayar' : 'Draf'];
            }
            $table[] = ['', 'JUMLAH', '', array_sum(array_column($monthSlips, 'base_salary')), array_sum(array_column($monthSlips, 'allowance')), null, null, array_sum(array_column($monthSlips, 'deductions')), array_sum(array_column($monthSlips, 'net')), ''];

            return $this->export((string) $this->exportFormat($request), sprintf('payroll-%d-%02d', $year, $month), 'Laporan Kinerja & Payroll Gaji', "{$unitName} · {$label}",
                ['No', 'Pegawai', 'Jabatan', 'Gaji pokok (Rp)', 'Tunjangan (Rp)', 'Honor & bonus (Rp)', 'Terlambat (hari)', 'Potongan (Rp)', 'Gaji bersih / THP (Rp)', 'Status kas'], $table);
        }
        if ($format = $this->exportFormat($request)) {
            $table = array_values(array_map(fn (array $s): array => [$s['name'], (string) $s['position'], $s['months'], $s['teaching_hours'], $s['gross'], $s['deductions'], $s['net']], $staff));
            $table[] = ['JUMLAH', '', null, array_sum(array_column($staff, 'teaching_hours')), array_sum(array_column($staff, 'gross')), array_sum(array_column($staff, 'deductions')), array_sum(array_column($staff, 'net'))];

            return $this->export($format, "rekap-penggajian-{$year}", 'Rekap Penggajian Tahunan', "{$unitName} · Tahun {$year}",
                ['Pegawai', 'Jabatan', 'Bulan', 'Total JP', 'Pendapatan (Rp)', 'Potongan (Rp)', 'Gaji bersih (Rp)'], $table);
        }

        $unitConsolidation = $unitId === null ? $this->payrollConsolidation($slips) : null;

        return Inertia::render('admin/reports/finance-payroll', [
            'months' => $months,
            'staff' => $staff,
            'unitConsolidation' => $unitConsolidation,
            'monthSlips' => $monthSlips,
            'filters' => ['year' => $year, 'unit' => $unitId, 'month' => $month],
            'yearOptions' => $this->yearOptions(PayrollSlip::query()->selectRaw('period')->pluck('period')->map(fn ($p) => CarbonImmutable::parse($p)->year)->unique()),
            'unitOptions' => CashAccountController::unitOptions(),
        ]);
    }

    // ── Bantuan ──────────────────────────────────────────────────────────

    /**
     * Periode SPJ K7: setahun, triwulan (q1–q4), atau bulan (m01–m12) dalam tahun anggaran.
     *
     * @return array{0: string, 1: string|null, 2: string|null, 3: string}
     */
    private function spjPeriod(Request $request, int $year): array
    {
        $p = $request->string('spj_period')->toString();
        if (preg_match('/^q([1-4])$/', $p, $m) === 1) {
            $start = CarbonImmutable::create($year, ((int) $m[1] - 1) * 3 + 1, 1);

            return [$p, $start->toDateString(), $start->addMonths(3)->toDateString(), "Triwulan {$m[1]} {$year}"];
        }
        if (preg_match('/^m(0[1-9]|1[0-2])$/', $p, $m) === 1) {
            $start = CarbonImmutable::create($year, (int) $m[1], 1);

            return [$p, $start->toDateString(), $start->addMonth()->toDateString(), $start->translatedFormat('F Y')];
        }

        return ['year', null, null, "Tahun anggaran {$year}"];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function spjPeriodOptions(): array
    {
        $out = [['value' => 'year', 'label' => 'Setahun penuh']];
        for ($q = 1; $q <= 4; $q++) {
            $out[] = ['value' => "q{$q}", 'label' => "Triwulan {$q}"];
        }
        for ($m = 1; $m <= 12; $m++) {
            $out[] = ['value' => sprintf('m%02d', $m), 'label' => CarbonImmutable::create(2000, $m, 1)->translatedFormat('F')];
        }

        return $out;
    }

    private function year(Request $request): int
    {
        $year = $request->integer('year') ?: CarbonImmutable::now(AppTimezone::name())->year;

        return max(2000, min(2100, $year));
    }

    /**
     * @param  Collection<int, mixed>  $years
     * @return list<int>
     */
    private function yearOptions(Collection $years): array
    {
        $list = [CarbonImmutable::now(AppTimezone::name())->year];
        foreach ($years as $y) {
            $list[] = (int) $y;
        }
        $list = array_values(array_unique($list));
        rsort($list);

        return $list;
    }

    /**
     * @return Collection<int, Unit>
     */
    private function units(): Collection
    {
        return Unit::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name'])->toBase();
    }

    private function exportFormat(Request $request): ?string
    {
        $f = $request->string('export')->toString();

        return in_array($f, ['pdf', 'excel'], true) ? $f : null;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|null>>  $rows
     */
    private function export(string $format, string $file, string $title, string $subtitle, array $headers, array $rows): HttpResponse
    {
        return $format === 'pdf'
            ? $this->exports->toPdfResponse("{$file}.pdf", $title, $subtitle, $headers, $rows)
            : $this->exports->toXlsxResponse("{$file}.xlsx", $headers, $rows);
    }

    /**
     * @return array{columns: list<string>, rows: list<array{label: string, values: array<string, int>, is_money: bool}>}
     */
    private function zisConsolidation(?string $start, ?string $end): array
    {
        $units = $this->units();
        $codeById = $units->pluck('code', 'id')->all();
        $codes = $units->pluck('code')->map(static fn (mixed $c): string => (string) $c)->values()->all();
        $in = array_fill_keys($codes, 0);
        $out = array_fill_keys($codes, 0);
        $net = array_fill_keys($codes, 0);

        $trx = ZisTransaction::query()->whereNull('cancelled_at')
            ->when($start !== null, fn ($q) => $q->where('transaction_date', '>=', $start))
            ->when($end !== null, fn ($q) => $q->where('transaction_date', '<', $end))
            ->get(['unit_id', 'kind', 'amount']);

        foreach ($trx as $t) {
            $code = $codeById[$t->unit_id] ?? null;
            if ($code === null) {
                continue;
            }
            if ($t->kind === ZisTransaction::RECEIPT) {
                $in[$code] += $t->amount;
            } else {
                $out[$code] += $t->amount;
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
                ['label' => 'ZIS diterima', 'values' => $in, 'is_money' => true],
                ['label' => 'ZIS disalurkan', 'values' => $out, 'is_money' => true],
                ['label' => 'Surplus / (defisit) periode', 'values' => $net, 'is_money' => true],
            ],
        ];
    }

    /**
     * @param  Collection<int, PayrollSlip>  $slips
     * @return array{columns: list<string>, rows: list<array{label: string, values: array<string, int>, is_money: bool}>}
     */
    private function payrollConsolidation(Collection $slips): array
    {
        $units = $this->units();
        $codeById = $units->pluck('code', 'id')->all();
        $codes = $units->pluck('code')->map(static fn (mixed $c): string => (string) $c)->values()->all();
        $gross = array_fill_keys($codes, 0);
        $deductions = array_fill_keys($codes, 0);
        $net = array_fill_keys($codes, 0);

        foreach ($slips as $s) {
            $code = $codeById[$s->unit_id] ?? null;
            if ($code === null) {
                continue;
            }
            $gross[$code] += $s->gross();
            $deductions[$code] += $s->deductions();
            $net[$code] += $s->net();
        }
        $gross['Total'] = array_sum($gross);
        $deductions['Total'] = array_sum($deductions);
        $net['Total'] = array_sum($net);

        return [
            'columns' => [...$codes, 'Total'],
            'rows' => [
                ['label' => 'Pendapatan kotor', 'values' => $gross, 'is_money' => true],
                ['label' => 'Potongan', 'values' => $deductions, 'is_money' => true],
                ['label' => 'Gaji bersih', 'values' => $net, 'is_money' => true],
            ],
        ];
    }
}
