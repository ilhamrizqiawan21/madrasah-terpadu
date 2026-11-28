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
use App\Models\Unit;
use App\Models\ZisTransaction;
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

    public function bos(Request $request): mixed
    {
        $year = $this->year($request);
        $units = $this->units();
        $start = CarbonImmutable::create($year, 1, 1)->toDateString();
        $end = CarbonImmutable::create($year + 1, 1, 1)->toDateString();
        $funds = CashAccount::query()->where('system_key', CashAccount::SYSTEM_BOS_INCOME)->pluck('id', 'unit_id');

        $rows = [];
        foreach ($units as $unit) {
            $fund = $funds[$unit->id] ?? null;
            $flow = fn (string $op, string $date) => $fund === null ? collect() : CashEntry::query()->where('funding_account_id', $fund)->where('entry_date', $op, $date);
            $opening = $fund === null ? 0 : (int) $flow('<', $start)->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0) AS v")->value('v');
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

            return $this->export($format, "laporan-kas-bos-{$year}", 'Laporan Kas Dana BOS', "Tahun anggaran {$year}",
                ['Unit', 'Uraian', 'Saldo awal (Rp)', 'Diterima (Rp)', 'Pagu RKAS (Rp)', 'Dibelanjakan (Rp)', 'Saldo (Rp)'], $table);
        }

        return Inertia::render('admin/reports/finance-bos', [
            'rows' => $rows,
            'year' => $year,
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

        $unitName = $unitId === null ? 'Semua unit' : (string) Unit::query()->whereKey($unitId)->value('name');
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

        return Inertia::render('admin/reports/finance-zis', [
            'categories' => $categories,
            'recipients' => $recipients,
            'donors' => $donors,
            'filters' => [...$range->toFilters(), 'unit' => $unitId],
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

        $unitName = $unitId === null ? 'Semua unit' : (string) Unit::query()->whereKey($unitId)->value('name');
        if ($format = $this->exportFormat($request)) {
            $table = array_map(fn (array $s): array => [$s['name'], (string) $s['position'], $s['months'], $s['teaching_hours'], $s['gross'], $s['deductions'], $s['net']], $staff);
            $table[] = ['JUMLAH', '', null, array_sum(array_column($staff, 'teaching_hours')), array_sum(array_column($staff, 'gross')), array_sum(array_column($staff, 'deductions')), array_sum(array_column($staff, 'net'))];

            return $this->export($format, "rekap-penggajian-{$year}", 'Rekap Penggajian Tahunan', "{$unitName} · Tahun {$year}",
                ['Pegawai', 'Jabatan', 'Bulan', 'Total JP', 'Pendapatan (Rp)', 'Potongan (Rp)', 'Gaji bersih (Rp)'], $table);
        }

        return Inertia::render('admin/reports/finance-payroll', [
            'months' => $months,
            'staff' => $staff,
            'filters' => ['year' => $year, 'unit' => $unitId],
            'yearOptions' => $this->yearOptions(PayrollSlip::query()->selectRaw('period')->pluck('period')->map(fn ($p) => CarbonImmutable::parse($p)->year)->unique()),
            'unitOptions' => CashAccountController::unitOptions(),
        ]);
    }

    // ── Bantuan ──────────────────────────────────────────────────────────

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
        return $years->push(CarbonImmutable::now(AppTimezone::name())->year)->map(fn (mixed $y): int => (int) $y)
            ->unique()->sortDesc()->values()->all();
    }

    /**
     * @return Collection<int, Unit>
     */
    private function units(): Collection
    {
        return Unit::query()->where('is_active', true)->orderBy('id')->get(['id', 'name'])->toBase();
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
}
