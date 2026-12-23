<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\InvoiceStatus;
use App\Models\AcademicYear;
use App\Models\CashAccount;
use App\Models\CashBox;
use App\Models\PpdbApplicant;
use App\Models\Unit;
use App\Services\Accounting\ManualJournalCashService;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Angka modul yang kini sudah dibangun untuk Dasbor Yayasan (susunan dasbor aplikasi lama):
 * Buku Kas (masuk, keluar, selisih, saldo, ketahanan kas), BOS, ZIS, PPDB, asrama, aset & perpustakaan.
 *
 * Nilai kas dihitung bersih per arah pos akun: entri pembalik (arah berlawanan) mengurangi, jadi
 * koreksi tidak tercatat ganda sebagai pemasukan atau pengeluaran. Jurnal manual yang menyentuh
 * rekening kas ikut dihitung (ADR-084), sehingga saldo di sini sama dengan Neraca.
 *
 * @phpstan-import-type Flow from ManualJournalCashService
 */
final class FoundationModulesService
{
    public function __construct(private readonly ManualJournalCashService $manualCash) {}

    /**
     * @return array{
     *     in: array{total: int, invoices: int, ppdb: int, wallet: int, bos: int, zis: int, loan: int, equity: int, asset: int, other: int},
     *     out: array{total: int, operational: int, payroll: int, bos: int, zis: int, asset: int, receivable: int, debt: int, equity: int},
     *     transfer_total: int,
     *     surplus: int,
     *     receivables: int,
     *     balance: int,
     *     avg_monthly_out: int,
     *     runway_months: float|null,
     *     has_entries: bool,
     *     cash_boxes: list<array{id: int, unit_id: int, unit_code: string, unit_name: string, kind: string, name: string, is_active: bool, opening: int, in: int, out: int, transfer_in: int, transfer_out: int, balance: int}>,
     *     by_unit: list<array{unit_id: int, code: string, name: string, in: int, out: int, transfer: int, surplus: int, receivables: int, balance: int}>
     * }
     */
    public function cash(?Unit $unit, ?CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = $this->netByKey($unit, $start, $end);
        $sum = fn (callable $match, string $dir): int => (int) collect($rows)
            ->filter(fn (array $r): bool => $r['direction'] === $dir && $match($r['key']))
            ->sum('net');

        $in = [
            'invoices' => $sum(fn (string $k): bool => str_starts_with($k, 'fee_'), 'in'),
            'ppdb' => $sum(fn (string $k): bool => in_array($k, ['ppdb', 'ppdb_fee', 'ppdb_entrance_fee'], true), 'in'),
            'wallet' => $sum(fn (string $k): bool => $k === CashAccount::SYSTEM_WALLET_DEPOSIT, 'in'),
            'bos' => $sum(fn (string $k): bool => $k === CashAccount::SYSTEM_BOS_INCOME, 'in'),
            'zis' => $sum(fn (string $k): bool => str_starts_with($k, 'zis_'), 'in'),
        ];
        $in['other'] = $sum(fn (string $k): bool => $k !== CashAccount::SYSTEM_TRANSFER, 'in') - array_sum($in);
        $out = [
            'payroll' => $sum(fn (string $k): bool => $k === CashAccount::SYSTEM_PAYROLL, 'out'),
            'bos' => $sum(fn (string $k): bool => $k === CashAccount::SYSTEM_BOS_EXPENSE, 'out'),
            'zis' => $sum(fn (string $k): bool => $k === CashAccount::SYSTEM_ZIS_DISTRIBUTION, 'out'),
        ];
        $out['operational'] = $sum(fn (string $k): bool => $k !== CashAccount::SYSTEM_TRANSFER, 'out') - array_sum($out);

        $allFlows = $this->manualCash->flows($unit?->id, null, $end);
        $periodFlows = $start === null ? $allFlows : array_values(array_filter($allFlows, fn (array $f): bool => $f['date'] >= $start->toDateString()));
        $manual = ['in' => [], 'out' => []];
        foreach ($periodFlows as $flow) {
            foreach ($flow['items'] as $item) {
                $manual[$item['side']][$item['key']] = ($manual[$item['side']][$item['key']] ?? 0) + $item['amount'];
            }
        }
        $in = [
            'invoices' => $in['invoices'] + ($manual['in']['invoices'] ?? 0),
            'ppdb' => $in['ppdb'] + ($manual['in']['ppdb'] ?? 0),
            'wallet' => $in['wallet'] + ($manual['in']['wallet'] ?? 0),
            'bos' => $in['bos'] + ($manual['in']['bos'] ?? 0),
            'zis' => $in['zis'] + ($manual['in']['zis'] ?? 0),
            'loan' => $manual['in']['loan'] ?? 0,
            'equity' => $manual['in']['equity'] ?? 0,
            'asset' => $manual['in']['asset'] ?? 0,
            'other' => $in['other'] + ($manual['in']['other'] ?? 0),
        ];
        $out = [
            'operational' => $out['operational'] + ($manual['out']['operational'] ?? 0),
            'payroll' => $out['payroll'] + ($manual['out']['payroll'] ?? 0),
            'bos' => $out['bos'] + ($manual['out']['bos'] ?? 0),
            'zis' => $out['zis'] + ($manual['out']['zis'] ?? 0),
            'asset' => $manual['out']['asset'] ?? 0,
            'receivable' => $manual['out']['receivable'] ?? 0,
            'debt' => $manual['out']['debt'] ?? 0,
            'equity' => $manual['out']['equity'] ?? 0,
        ];
        $totalIn = array_sum($in);
        $totalOut = array_sum($out);

        $transferTotal = $this->transferVolume($unit, $start, $end) + array_sum(array_column($periodFlows, 'transfer'));
        $receivables = $this->receivablesTotal($unit, $end);
        $cashBoxes = $this->cashBoxBreakdown($unit, $start, $end, $allFlows);
        $byUnit = $this->unitBreakdown($unit, $start, $end, $cashBoxes, $periodFlows);

        $all = $this->netByKey($unit, null, $end);
        $balance = (int) DB::table('cash_entries')
            ->when($unit !== null, fn (Builder $q) => $q->where('unit_id', $unit?->id))
            ->whereDate('entry_date', '<=', $end->toDateString())
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0) AS bal")
            ->value('bal') + array_sum(array_column($allFlows, 'in')) - array_sum(array_column($allFlows, 'out'));

        $monthStart = $end->startOfMonth();
        $last3Start = $monthStart->subMonthsNoOverflow(3);
        $last3 = $this->netByKey($unit, $last3Start, $monthStart->subDay()->endOfDay());
        $last3Out = (int) collect($last3)->filter(fn (array $r): bool => $r['direction'] === 'out' && $r['key'] !== CashAccount::SYSTEM_TRANSFER)->sum('net');
        foreach ($allFlows as $flow) {
            if ($flow['date'] < $last3Start->toDateString() || $flow['date'] >= $monthStart->toDateString()) {
                continue;
            }
            foreach ($flow['items'] as $item) {
                // Pembelian aset, piutang, dan pembayaran hutang bukan biaya operasional bulanan.
                if ($item['side'] === 'out' && in_array($item['key'], ['operational', 'payroll', 'bos', 'zis'], true)) {
                    $last3Out += $item['amount'];
                }
            }
        }
        $avgOut = (int) round($last3Out / 3);

        return [
            'in' => ['total' => $totalIn, ...$in],
            'out' => ['total' => $totalOut, ...$out],
            'transfer_total' => $transferTotal,
            'surplus' => $totalIn - $totalOut,
            'receivables' => $receivables,
            'balance' => $balance,
            'avg_monthly_out' => $avgOut,
            'runway_months' => $avgOut > 0 ? round($balance / $avgOut, 1) : null,
            'has_entries' => $all !== [] || $allFlows !== [],
            'cash_boxes' => $cashBoxes,
            'by_unit' => $byUnit,
        ];
    }

    /**
     * @return array{bos: array{received: int, spent: int, balance: int, year: int}, zis: array{received: int, distributed: int, balance: int}, ppdb: array{year: ?string, applicants: int, paid: int, passed: int, converted: int, quota: int}, dormitory: array{occupied: int, capacity: int}, assets: array{total: int, damaged: int, books: int, on_loan: int, overdue: int}}
     */
    public function modules(?Unit $unit, CarbonImmutable $end): array
    {
        $yearStart = $end->startOfYear();
        $bosYear = $this->netByKey($unit, $yearStart, $end);
        $pick = fn (array $rows, callable $match): int => (int) collect($rows)->filter(fn (array $r): bool => $match($r['key']))->sum('net');
        $bosIn = $pick($bosYear, fn (string $k): bool => $k === CashAccount::SYSTEM_BOS_INCOME);
        $bosOut = $pick($bosYear, fn (string $k): bool => $k === CashAccount::SYSTEM_BOS_EXPENSE);

        $all = $this->netByKey($unit, null, $end);
        $zisIn = $pick($all, fn (string $k): bool => str_starts_with($k, 'zis_') && $k !== CashAccount::SYSTEM_ZIS_DISTRIBUTION);
        $zisOut = $pick($all, fn (string $k): bool => $k === CashAccount::SYSTEM_ZIS_DISTRIBUTION);

        $yearId = AcademicYear::query()->orderByDesc('starts_on')->value('id');
        $ppdb = fn () => PpdbApplicant::query()->when($unit !== null, fn ($q) => $q->where('unit_id', $unit?->id))
            ->whereHas('wave', fn ($q) => $q->where('academic_year_id', $yearId));
        $quota = (int) DB::table('ppdb_waves')->where('academic_year_id', $yearId)
            ->when($unit !== null, fn (Builder $q) => $q->where('unit_id', $unit?->id))->sum('quota');

        $rooms = DB::table('dormitory_rooms')->where('is_active', true)->when($unit !== null, fn (Builder $q) => $q->where('unit_id', $unit?->id));
        $today = CarbonImmutable::now(AppTimezone::name())->toDateString();

        return [
            'bos' => ['received' => $bosIn, 'spent' => $bosOut, 'balance' => $bosIn - $bosOut, 'year' => $end->year],
            'zis' => ['received' => $zisIn, 'distributed' => $zisOut, 'balance' => $zisIn - $zisOut],
            'ppdb' => [
                'year' => $yearId !== null ? AcademicYear::query()->whereKey($yearId)->value('name') : null,
                'applicants' => $ppdb()->count(),
                'paid' => $ppdb()->where('status', '!=', PpdbApplicant::REGISTERED)->count(),
                'passed' => $ppdb()->where('decision', 'passed')->count(),
                'converted' => $ppdb()->where('status', PpdbApplicant::CONVERTED)->count(),
                'quota' => $quota,
            ],
            'dormitory' => [
                'occupied' => DB::table('dormitory_placements')->whereNull('left_on')->whereIn('dormitory_room_id', (clone $rooms)->select('id'))->count(),
                'capacity' => (int) (clone $rooms)->sum('capacity'),
            ],
            'assets' => [
                'total' => (int) DB::table('inventory_assets')->when($unit !== null, fn (Builder $q) => $q->where('unit_id', $unit?->id))->sum('quantity'),
                'damaged' => (int) DB::table('inventory_assets')->when($unit !== null, fn (Builder $q) => $q->where('unit_id', $unit?->id))->where('condition', '!=', 'good')->sum('quantity'),
                'books' => (int) DB::table('books')->when($unit !== null, fn (Builder $q) => $q->where('unit_id', $unit?->id))->sum('stock'),
                'on_loan' => DB::table('book_loans')->when($unit !== null, fn (Builder $q) => $q->where('unit_id', $unit?->id))->where('status', 'borrowed')->count(),
                'overdue' => DB::table('book_loans')->when($unit !== null, fn (Builder $q) => $q->where('unit_id', $unit?->id))->where('status', 'borrowed')->whereDate('due_on', '<', $today)->count(),
            ],
        ];
    }

    /**
     * Kas masuk dan keluar bersih per bulan dalam satu tahun (grafik "Arus kas masuk vs pengeluaran").
     *
     * @return list<array{month: int, in: int, out: int}>
     */
    public function monthly(?Unit $unit, int $year): array
    {
        $rows = DB::table('cash_entries')
            ->join('cash_accounts', 'cash_accounts.id', '=', 'cash_entries.cash_account_id')
            ->when($unit !== null, fn (Builder $q) => $q->where('cash_entries.unit_id', $unit?->id))
            ->whereDate('cash_entries.entry_date', '>=', "{$year}-01-01")
            ->whereDate('cash_entries.entry_date', '<=', "{$year}-12-31")
            ->get(['cash_entries.entry_date', 'cash_entries.direction as ed', 'cash_entries.amount', 'cash_accounts.direction as ad']);

        $in = array_fill(1, 12, 0);
        $out = array_fill(1, 12, 0);
        foreach ($rows as $r) {
            $m = (int) substr((string) $r->entry_date, 5, 2);
            $signed = $r->ed === $r->ad ? (int) $r->amount : -(int) $r->amount;
            if ($r->ad === 'in') {
                $in[$m] += $signed;
            } else {
                $out[$m] += $signed;
            }
        }

        $yearStart = CarbonImmutable::create($year, 1, 1) ?? CarbonImmutable::now();
        foreach ($this->manualCash->flows($unit?->id, $yearStart, $yearStart->endOfYear()) as $flow) {
            $m = (int) substr($flow['date'], 5, 2);
            $in[$m] += $flow['in'];
            $out[$m] += $flow['out'];
        }

        $result = [];
        foreach (range(1, 12) as $m) {
            $result[] = ['month' => $m, 'in' => $in[$m], 'out' => $out[$m]];
        }

        return $result;
    }

    /**
     * Nilai bersih per pos akun (kunci = system_key, atau '' untuk pos buatan pengguna).
     *
     * @return list<array{key: string, direction: string, net: int}>
     */
    private function netByKey(?Unit $unit, ?CarbonImmutable $start, CarbonImmutable $end): array
    {
        return array_values(DB::table('cash_entries')
            ->join('cash_accounts', 'cash_accounts.id', '=', 'cash_entries.cash_account_id')
            ->when($unit !== null, fn (Builder $q) => $q->where('cash_entries.unit_id', $unit?->id))
            ->when($start !== null, fn (Builder $q) => $q->whereDate('cash_entries.entry_date', '>=', $start?->toDateString()))
            ->whereDate('cash_entries.entry_date', '<=', $end->toDateString())
            ->where(fn (Builder $q) => $q->whereNull('cash_entries.source_type')->orWhere('cash_entries.source_type', '!=', 'transfer'))
            ->groupBy('cash_accounts.system_key', 'cash_accounts.direction')
            ->selectRaw('cash_accounts.system_key as k, cash_accounts.direction as d, SUM(CASE WHEN cash_entries.direction = cash_accounts.direction THEN cash_entries.amount ELSE -cash_entries.amount END) as net')
            ->get()
            ->map(fn (object $r): array => ['key' => (string) ($r->k ?? ''), 'direction' => (string) $r->d, 'net' => (int) $r->net])
            ->all());
    }

    private function transferVolume(?Unit $unit, ?CarbonImmutable $start, CarbonImmutable $end): int
    {
        return (int) DB::table('cash_entries')
            ->when($unit !== null, fn (Builder $q) => $q->where('unit_id', $unit?->id))
            ->when($start !== null, fn (Builder $q) => $q->whereDate('entry_date', '>=', $start?->toDateString()))
            ->whereDate('entry_date', '<=', $end->toDateString())
            ->where('source_type', 'transfer')
            ->where('direction', 'out')
            ->whereNull('reverses_entry_id')
            ->whereNotIn('id', DB::table('cash_entries')->whereNotNull('reverses_entry_id')->select('reverses_entry_id'))
            ->sum('amount');
    }

    private function receivablesTotal(?Unit $unit, CarbonImmutable $end): int
    {
        return (int) DB::table('invoices')
            ->join('students', 'students.id', '=', 'invoices.student_id')
            ->whereNull('students.deleted_at')
            ->whereNull('invoices.deleted_at')
            ->when($unit !== null, fn (Builder $q) => $q->where('students.unit_id', $unit?->id))
            ->whereIn('invoices.status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value])
            ->whereDate('invoices.due_date', '<=', $end->toDateString())
            ->selectRaw('COALESCE(SUM(CASE WHEN (invoices.amount - invoices.adjustment_total - invoices.paid_total) > 0 THEN (invoices.amount - invoices.adjustment_total - invoices.paid_total) ELSE 0 END), 0) AS total')
            ->value('total');
    }

    /**
     * @param  list<Flow>  $allFlows
     * @return list<array{id: int, unit_id: int, unit_code: string, unit_name: string, kind: string, name: string, is_active: bool, opening: int, in: int, out: int, transfer_in: int, transfer_out: int, balance: int}>
     */
    private function cashBoxBreakdown(?Unit $unit, ?CarbonImmutable $start, CarbonImmutable $end, array $allFlows): array
    {
        $boxes = CashBox::query()
            ->with('unit:id,code,name')
            ->when($unit !== null, fn ($q) => $q->where('unit_id', $unit?->id))
            ->orderBy('unit_id')
            ->orderByDesc('is_default')
            ->orderBy('kind')
            ->orderBy('name')
            ->get(['id', 'unit_id', 'kind', 'name', 'is_active']);

        if ($boxes->isEmpty()) {
            return [];
        }

        $startStr = $start?->toDateString();
        $endStr = $end->toDateString();

        $openings = $startStr === null ? [] : DB::table('cash_entries')
            ->whereNotNull('cash_box_id')
            ->when($unit !== null, fn (Builder $q) => $q->where('unit_id', $unit?->id))
            ->whereDate('entry_date', '<', $startStr)
            ->groupBy('cash_box_id')
            ->selectRaw("cash_box_id, COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0) AS bal")
            ->pluck('bal', 'cash_box_id')
            ->all();

        $period = DB::table('cash_entries')
            ->whereNotNull('cash_box_id')
            ->when($unit !== null, fn (Builder $q) => $q->where('unit_id', $unit?->id))
            ->when($startStr !== null, fn (Builder $q) => $q->whereDate('entry_date', '>=', $startStr))
            ->whereDate('entry_date', '<=', $endStr)
            ->groupBy('cash_box_id')
            ->selectRaw("cash_box_id,
                COALESCE(SUM(CASE WHEN (source_type IS NULL OR source_type != 'transfer') AND direction = 'in' THEN amount ELSE 0 END), 0) AS norm_in,
                COALESCE(SUM(CASE WHEN (source_type IS NULL OR source_type != 'transfer') AND direction = 'out' THEN amount ELSE 0 END), 0) AS norm_out,
                COALESCE(SUM(CASE WHEN source_type = 'transfer' AND direction = 'in' THEN amount ELSE 0 END), 0) AS trf_in,
                COALESCE(SUM(CASE WHEN source_type = 'transfer' AND direction = 'out' THEN amount ELSE 0 END), 0) AS trf_out")
            ->get()
            ->keyBy('cash_box_id');

        $manual = [];
        foreach ($allFlows as $flow) {
            $before = $startStr !== null && $flow['date'] < $startStr;
            foreach ($flow['boxes'] as $boxId => $m) {
                $manual[$boxId] ??= ['opening' => 0, 'in' => 0, 'out' => 0, 'transfer_in' => 0, 'transfer_out' => 0];
                if ($before) {
                    $manual[$boxId]['opening'] += $m['in'] - $m['out'] + $m['transfer_in'] - $m['transfer_out'];
                } else {
                    $manual[$boxId]['in'] += $m['in'];
                    $manual[$boxId]['out'] += $m['out'];
                    $manual[$boxId]['transfer_in'] += $m['transfer_in'];
                    $manual[$boxId]['transfer_out'] += $m['transfer_out'];
                }
            }
        }

        $out = [];
        foreach ($boxes as $b) {
            $mj = $manual[$b->id] ?? ['opening' => 0, 'in' => 0, 'out' => 0, 'transfer_in' => 0, 'transfer_out' => 0];
            $open = (int) ($openings[$b->id] ?? 0) + $mj['opening'];
            $p = $period->get($b->id);
            $normIn = (int) ($p->norm_in ?? 0) + $mj['in'];
            $normOut = (int) ($p->norm_out ?? 0) + $mj['out'];
            $trfIn = (int) ($p->trf_in ?? 0) + $mj['transfer_in'];
            $trfOut = (int) ($p->trf_out ?? 0) + $mj['transfer_out'];
            $balance = $open + $normIn - $normOut + $trfIn - $trfOut;

            if (! $b->is_active && $open === 0 && $normIn === 0 && $normOut === 0 && $trfIn === 0 && $trfOut === 0) {
                continue;
            }

            $out[] = [
                'id' => $b->id,
                'unit_id' => $b->unit_id,
                'unit_code' => $b->unit->code,
                'unit_name' => $b->unit->name,
                'kind' => $b->kind,
                'name' => $b->name,
                'is_active' => $b->is_active,
                'opening' => $open,
                'in' => $normIn,
                'out' => $normOut,
                'transfer_in' => $trfIn,
                'transfer_out' => $trfOut,
                'balance' => $balance,
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{unit_id: int, balance: int}>  $cashBoxes
     * @param  list<Flow>  $periodFlows
     * @return list<array{unit_id: int, code: string, name: string, in: int, out: int, transfer: int, surplus: int, receivables: int, balance: int}>
     */
    private function unitBreakdown(?Unit $unit, ?CarbonImmutable $start, CarbonImmutable $end, array $cashBoxes, array $periodFlows): array
    {
        $units = Unit::query()
            ->where('is_active', true)
            ->when($unit !== null, fn ($q) => $q->where('id', $unit?->id))
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        $startStr = $start?->toDateString();
        $endStr = $end->toDateString();

        $flows = DB::table('cash_entries')
            ->join('cash_accounts', 'cash_accounts.id', '=', 'cash_entries.cash_account_id')
            // Pembalik (paling banyak satu per entri) menandai mutasi yang sudah dibatalkan.
            ->leftJoin('cash_entries as transfer_rev', 'transfer_rev.reverses_entry_id', '=', 'cash_entries.id')
            ->when($unit !== null, fn (Builder $q) => $q->where('cash_entries.unit_id', $unit?->id))
            ->when($startStr !== null, fn (Builder $q) => $q->whereDate('cash_entries.entry_date', '>=', $startStr))
            ->whereDate('cash_entries.entry_date', '<=', $endStr)
            ->groupBy('cash_entries.unit_id')
            ->selectRaw("cash_entries.unit_id,
                COALESCE(SUM(CASE WHEN (cash_entries.source_type IS NULL OR cash_entries.source_type != 'transfer') AND cash_accounts.direction = 'in' THEN (CASE WHEN cash_entries.direction = 'in' THEN cash_entries.amount ELSE -cash_entries.amount END) ELSE 0 END), 0) AS net_in,
                COALESCE(SUM(CASE WHEN (cash_entries.source_type IS NULL OR cash_entries.source_type != 'transfer') AND cash_accounts.direction = 'out' THEN (CASE WHEN cash_entries.direction = 'out' THEN cash_entries.amount ELSE -cash_entries.amount END) ELSE 0 END), 0) AS net_out,
                COALESCE(SUM(CASE WHEN cash_entries.source_type = 'transfer' AND cash_entries.direction = 'out' AND cash_entries.reverses_entry_id IS NULL AND transfer_rev.id IS NULL THEN cash_entries.amount ELSE 0 END), 0) AS trf")
            ->get()
            ->keyBy('unit_id');

        $receivables = DB::table('invoices')
            ->join('students', 'students.id', '=', 'invoices.student_id')
            ->whereNull('students.deleted_at')
            ->whereNull('invoices.deleted_at')
            ->when($unit !== null, fn (Builder $q) => $q->where('students.unit_id', $unit?->id))
            ->whereIn('invoices.status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value])
            ->whereDate('invoices.due_date', '<=', $endStr)
            ->groupBy('students.unit_id')
            ->selectRaw('students.unit_id, COALESCE(SUM(CASE WHEN (invoices.amount - invoices.adjustment_total - invoices.paid_total) > 0 THEN (invoices.amount - invoices.adjustment_total - invoices.paid_total) ELSE 0 END), 0) AS total')
            ->pluck('total', 'unit_id')
            ->all();

        $boxBalancesByUnit = [];
        foreach ($cashBoxes as $box) {
            $boxBalancesByUnit[$box['unit_id']] = ($boxBalancesByUnit[$box['unit_id']] ?? 0) + $box['balance'];
        }

        $manual = [];
        foreach ($periodFlows as $flow) {
            $manual[$flow['unit_id']] ??= ['in' => 0, 'out' => 0, 'transfer' => 0];
            $manual[$flow['unit_id']]['in'] += $flow['in'];
            $manual[$flow['unit_id']]['out'] += $flow['out'];
            $manual[$flow['unit_id']]['transfer'] += $flow['transfer'];
        }

        $out = [];
        foreach ($units as $u) {
            $mj = $manual[$u->id] ?? ['in' => 0, 'out' => 0, 'transfer' => 0];
            $f = $flows->get($u->id);
            $in = (int) ($f->net_in ?? 0) + $mj['in'];
            $outAmt = (int) ($f->net_out ?? 0) + $mj['out'];
            $trf = (int) ($f->trf ?? 0) + $mj['transfer'];
            $out[] = [
                'unit_id' => $u->id,
                'code' => $u->code,
                'name' => $u->name,
                'in' => $in,
                'out' => $outAmt,
                'transfer' => $trf,
                'surplus' => $in - $outAmt,
                'receivables' => (int) ($receivables[$u->id] ?? 0),
                'balance' => (int) ($boxBalancesByUnit[$u->id] ?? 0),
            ];
        }

        return $out;
    }
}
