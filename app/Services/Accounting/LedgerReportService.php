<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\CashAccount;
use App\Models\CashBox;
use App\Models\CashEntry;
use App\Models\LedgerAccount;
use App\Models\LedgerMapping;
use Illuminate\Support\Facades\DB;

/**
 * Menurunkan jurnal berpasangan dari Buku Kas Umum + jurnal manual, lalu menghitung neraca saldo,
 * buku besar, laba rugi, dan neraca (ADR-037). Tidak menulis data apa pun.
 *
 * Satu entri kas = dua baris: masuk → debit Kas/Bank, kredit akun pos; keluar → debit akun pos,
 * kredit Kas/Bank. Entri pembalik sudah berarah terbalik sehingga otomatis saling meniadakan.
 */
final class LedgerReportService
{
    public function __construct(private readonly LedgerAccountService $accounts) {}

    /**
     * @return array{
     *     accounts: list<LedgerAccount>,
     *     rows: array<int, array{open: int, debit: int, credit: int}>,
     *     detail: list<array{date: string, ref: string, description: string, source: string, debit: int, credit: int}>
     * } open = debit − kredit sebelum $from (bertanda); debit/credit = mutasi dalam periode.
     */
    public function compute(int $unitId, ?string $from, string $to, ?int $detailAccountId = null): array
    {
        $ids = $this->accounts->ensureDefaults($unitId);
        $boxAccounts = [];
        foreach (CashBox::query()->where('unit_id', $unitId)->get() as $cashBox) {
            $ledgerAccount = $cashBox->ledger_account_id !== null
                ? null
                : $this->accounts->ensureCashBoxAccount($cashBox);
            $boxAccounts[$cashBox->id] = (int) ($cashBox->ledger_account_id ?? $ledgerAccount?->id);
        }
        $accounts = array_values(LedgerAccount::query()->where('unit_id', $unitId)->orderBy('code')->orderBy('id')->get()->all());
        $rows = [];
        foreach ($accounts as $a) {
            $rows[$a->id] = ['open' => 0, 'debit' => 0, 'credit' => 0];
        }
        $detail = [];

        $post = function (int $accountId, string $date, int $debit, int $credit, string $ref, string $description, string $source) use (&$rows, &$detail, $from, $detailAccountId): void {
            if (! isset($rows[$accountId])) {
                return;
            }
            if ($from !== null && $date < $from) {
                $rows[$accountId]['open'] += $debit - $credit;

                return;
            }
            $rows[$accountId]['debit'] += $debit;
            $rows[$accountId]['credit'] += $credit;
            if ($accountId === $detailAccountId) {
                $detail[] = ['date' => $date, 'ref' => $ref, 'description' => $description, 'source' => $source, 'debit' => $debit, 'credit' => $credit];
            }
        };

        $meta = CashAccount::query()->where('unit_id', $unitId)->get(['id', 'direction', 'system_key'])
            ->keyBy('id');
        $mapped = LedgerMapping::query()->where('unit_id', $unitId)->pluck('ledger_account_id', 'cash_account_id')->all();
        $counter = [];
        foreach ($meta as $id => $c) {
            $counter[$id] = (int) ($mapped[$id] ?? $ids[LedgerAccountService::defaultKeyFor($c->direction, $c->system_key)]);
        }

        $entries = CashEntry::query()->where('unit_id', $unitId)->whereDate('entry_date', '<=', $to)
            ->orderBy('id')->select(['id', 'entry_date', 'cash_account_id', 'direction', 'amount', 'cash_box', 'cash_box_id', 'reference_no', 'description'])->cursor();
        foreach ($entries as $e) {
            $date = $e->entry_date->toDateString();
            $box = $e->cash_box_id !== null && isset($boxAccounts[$e->cash_box_id])
                ? $boxAccounts[$e->cash_box_id]
                : $ids[$e->cash_box === 'cash' ? 'kas' : 'bank'];
            $other = $counter[$e->cash_account_id] ?? $ids[$e->direction === CashAccount::IN ? 'income_other' : 'expense_other'];
            $ref = $e->reference_no ?? sprintf('%s/%s/%06d', $e->direction === CashAccount::IN ? 'BKM' : 'BKK', $e->entry_date->format('Y/m'), $e->id);
            if ($e->direction === CashAccount::IN) {
                $post($box, $date, $e->amount, 0, $ref, $e->description, 'Buku Kas');
                $post($other, $date, 0, $e->amount, $ref, $e->description, 'Buku Kas');
            } else {
                $post($other, $date, $e->amount, 0, $ref, $e->description, 'Buku Kas');
                $post($box, $date, 0, $e->amount, $ref, $e->description, 'Buku Kas');
            }
        }

        $lines = DB::table('journal_lines')->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journals.unit_id', $unitId)->whereDate('journals.entry_date', '<=', $to)
            ->orderBy('journals.id')->orderBy('journal_lines.id')
            ->select(['journal_lines.ledger_account_id', 'journal_lines.debit', 'journal_lines.credit', 'journal_lines.memo', 'journals.entry_date', 'journals.number', 'journals.description'])
            ->cursor();
        foreach ($lines as $l) {
            $post(
                (int) $l->ledger_account_id, substr((string) $l->entry_date, 0, 10), (int) $l->debit, (int) $l->credit,
                (string) $l->number, trim($l->description.($l->memo !== null ? ' — '.$l->memo : '')), 'Jurnal manual',
            );
        }

        usort($detail, static fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        return ['accounts' => $accounts, 'rows' => $rows, 'detail' => $detail];
    }

    /**
     * Saldo akhir menurut sisi normal akun.
     *
     * @param  array{open: int, debit: int, credit: int}  $row
     */
    public static function natural(LedgerAccount $account, array $row, bool $closing = true): int
    {
        $net = $row['open'] + ($closing ? $row['debit'] - $row['credit'] : 0);

        return $account->isDebitNormal() ? $net : -$net;
    }

    /**
     * Laba rugi periode.
     *
     * @return array{income: list<array{code: string, name: string, amount: int}>, expense: list<array{code: string, name: string, amount: int}>, total_income: int, total_expense: int, net: int}
     */
    public function profitLoss(int $unitId, string $from, string $to): array
    {
        $data = $this->compute($unitId, $from, $to);
        $income = [];
        $expense = [];
        foreach ($data['accounts'] as $a) {
            $r = $data['rows'][$a->id];
            if ($a->type === 'income') {
                $amount = $r['credit'] - $r['debit'];
                if ($amount !== 0) {
                    $income[] = ['code' => $a->code, 'name' => $a->name, 'amount' => $amount];
                }
            } elseif ($a->type === 'expense') {
                $amount = $r['debit'] - $r['credit'];
                if ($amount !== 0) {
                    $expense[] = ['code' => $a->code, 'name' => $a->name, 'amount' => $amount];
                }
            }
        }
        $totalIncome = array_sum(array_column($income, 'amount'));
        $totalExpense = array_sum(array_column($expense, 'amount'));

        return ['income' => $income, 'expense' => $expense, 'total_income' => $totalIncome, 'total_expense' => $totalExpense, 'net' => $totalIncome - $totalExpense];
    }

    /**
     * Posisi keuangan per tanggal. Laba berjalan = seluruh pendapatan − beban sampai tanggal itu
     * (belum ada tutup buku tahunan).
     *
     * @return array{assets: list<array{code: string, name: string, amount: int}>, liabilities: list<array{code: string, name: string, amount: int}>, equity: list<array{code: string, name: string, amount: int}>, total_assets: int, total_liabilities: int, total_equity: int, earnings: int, difference: int}
     */
    public function balanceSheet(int $unitId, string $asOf): array
    {
        $data = $this->compute($unitId, null, $asOf);
        $groups = ['asset' => [], 'liability' => [], 'equity' => []];
        $earnings = 0;
        foreach ($data['accounts'] as $a) {
            $amount = self::natural($a, $data['rows'][$a->id]);
            if ($a->type === 'income') {
                $earnings += $amount;
            } elseif ($a->type === 'expense') {
                $earnings -= $amount;
            } elseif ($amount !== 0 || $a->system_key === 'kas' || $a->system_key === 'bank') {
                $groups[$a->type][] = ['code' => $a->code, 'name' => $a->name, 'amount' => $amount];
            }
        }
        $assets = array_sum(array_column($groups['asset'], 'amount'));
        $liabilities = array_sum(array_column($groups['liability'], 'amount'));
        $equity = array_sum(array_column($groups['equity'], 'amount')) + $earnings;

        return [
            'assets' => $groups['asset'], 'liabilities' => $groups['liability'], 'equity' => $groups['equity'],
            'total_assets' => $assets, 'total_liabilities' => $liabilities, 'total_equity' => $equity,
            'earnings' => $earnings, 'difference' => $assets - $liabilities - $equity,
        ];
    }
}
