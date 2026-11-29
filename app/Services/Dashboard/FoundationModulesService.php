<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Models\AcademicYear;
use App\Models\CashAccount;
use App\Models\PpdbApplicant;
use App\Models\Unit;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Angka modul yang kini sudah dibangun untuk Dasbor Yayasan (susunan dasbor aplikasi lama):
 * Buku Kas (masuk, keluar, selisih, saldo, ketahanan kas), BOS, ZIS, PPDB, asrama, aset & perpustakaan.
 *
 * Nilai kas dihitung bersih per arah pos akun: entri pembalik (arah berlawanan) mengurangi, jadi
 * koreksi tidak tercatat ganda sebagai pemasukan atau pengeluaran.
 */
final class FoundationModulesService
{
    /**
     * @return array{in: array{total: int, invoices: int, wallet: int, bos: int, zis: int, other: int}, out: array{total: int, operational: int, payroll: int, bos: int, zis: int}, surplus: int, balance: int, avg_monthly_out: int, runway_months: float|null, has_entries: bool}
     */
    public function cash(?Unit $unit, ?CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = $this->netByKey($unit, $start, $end);
        $sum = fn (callable $match, string $dir): int => (int) collect($rows)->filter(fn (array $r): bool => $r['direction'] === $dir && $match($r['key']))->sum('net');

        $in = [
            'invoices' => $sum(fn (string $k): bool => str_starts_with($k, 'fee_'), 'in'),
            'wallet' => $sum(fn (string $k): bool => $k === CashAccount::SYSTEM_WALLET_DEPOSIT, 'in'),
            'bos' => $sum(fn (string $k): bool => $k === CashAccount::SYSTEM_BOS_INCOME, 'in'),
            'zis' => $sum(fn (string $k): bool => str_starts_with($k, 'zis_'), 'in'),
        ];
        $in['other'] = $sum(fn (): bool => true, 'in') - array_sum($in);
        $out = [
            'payroll' => $sum(fn (string $k): bool => $k === CashAccount::SYSTEM_PAYROLL, 'out'),
            'bos' => $sum(fn (string $k): bool => $k === CashAccount::SYSTEM_BOS_EXPENSE, 'out'),
            'zis' => $sum(fn (string $k): bool => $k === CashAccount::SYSTEM_ZIS_DISTRIBUTION, 'out'),
        ];
        $out['operational'] = $sum(fn (): bool => true, 'out') - array_sum($out);
        $totalIn = array_sum($in);
        $totalOut = array_sum($out);

        $all = $this->netByKey($unit, null, $end);
        $balance = (int) collect($all)->sum(fn (array $r): int => $r['direction'] === 'in' ? $r['net'] : -$r['net']);

        $monthStart = $end->startOfMonth();
        $last3 = $this->netByKey($unit, $monthStart->subMonthsNoOverflow(3), $monthStart->subDay()->endOfDay());
        $avgOut = (int) round(collect($last3)->where('direction', 'out')->sum('net') / 3);

        return [
            'in' => ['total' => $totalIn, ...$in],
            'out' => ['total' => $totalOut, ...$out],
            'surplus' => $totalIn - $totalOut,
            'balance' => $balance,
            'avg_monthly_out' => $avgOut,
            'runway_months' => $avgOut > 0 ? round($balance / $avgOut, 1) : null,
            'has_entries' => $all !== [],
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
            ->groupBy('cash_accounts.system_key', 'cash_accounts.direction')
            ->selectRaw('cash_accounts.system_key as k, cash_accounts.direction as d, SUM(CASE WHEN cash_entries.direction = cash_accounts.direction THEN cash_entries.amount ELSE -cash_entries.amount END) as net')
            ->get()
            ->map(fn (object $r): array => ['key' => (string) ($r->k ?? ''), 'direction' => (string) $r->d, 'net' => (int) $r->net])
            ->all());
    }
}
