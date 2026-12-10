<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\CashAccount;
use App\Models\CashBox;
use App\Models\CashEntry;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use Illuminate\Database\Query\Builder as QueryBuilder;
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
    /** @var array<string, string> */
    public const array SOURCE_LABELS = [
        'manual' => 'Jurnal Manual',
        'payment' => 'Tagihan Siswa',
        'wallet_topup' => 'Isi Saldo Kantin',
        'ppdb' => 'PPDB',
        'ppdb_fee' => 'PPDB',
        'ppdb_entrance_fee' => 'Uang Pangkal PPDB',
        'ppdb_first_month_spp' => 'SPP Bulan Pertama PPDB',
        'bos_tranche' => 'Dana BOS Masuk',
        'bos_expense' => 'BKU BOS',
        'zis_receipt' => 'ZIS Masuk',
        'zis_distribution' => 'Penyaluran ZIS',
        'payroll' => 'Penggajian',
        'transfer' => 'Mutasi Rekening',
        'expense' => 'Pengeluaran Buku Kas',
        'external_income' => 'Pemasukan Lain',
        'legacy' => 'Impor Aplikasi Lama',
        'cash_book' => 'Buku Kas',
    ];

    /** @var array<string, string> */
    public const array SOURCE_FILTERS = [
        'manual' => 'Jurnal Manual',
        'payment' => 'Tagihan Siswa',
        'wallet_topup' => 'Isi Saldo Kantin',
        'ppdb' => 'PPDB',
        'bos' => 'Dana BOS (Masuk & BKU)',
        'zis' => 'Zakat & Infak (ZIS)',
        'payroll' => 'Penggajian',
        'transfer' => 'Mutasi Rekening',
        'expense' => 'Pengeluaran Buku Kas',
        'legacy' => 'Impor Aplikasi Lama',
        'cash_book' => 'Pemasukan / Buku Kas Lain',
    ];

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

        $counter = [];
        foreach (CashAccount::query()->where('unit_id', $unitId)->get() as $cashAccount) {
            $ledgerAccount = $cashAccount->ledger_account_id !== null
                ? null
                : $this->accounts->ensureCashAccountLedger($cashAccount);
            $counter[$cashAccount->id] = (int) ($cashAccount->ledger_account_id ?? $ledgerAccount?->id);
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

    /**
     * Daftar jurnal terintegrasi (Buku Kas Umum + jurnal manual) berpaginasi di server.
     *
     * @param  array{from?: string|null, to?: string|null, source?: string|null, account_id?: int|null, search?: string}  $filters
     * @return array{data: list<array<string, mixed>>, meta: array{current_page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null}}
     */
    public function journals(int $unitId, array $filters, int $perPage = 25): array
    {
        $ids = $this->accounts->ensureDefaults($unitId);
        $paginator = $this->journalUnionQuery($unitId, $filters, $ids)
            ->orderByDesc('entry_date')
            ->orderByDesc('row_id')
            ->paginate($perPage)
            ->withQueryString();

        $presented = $this->presentJournalBatch($unitId, $paginator->items(), $ids);

        return [
            'data' => $presented,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ];
    }

    /**
     * Baris ekspor jurnal terintegrasi sesuai filter (diproses per batch 200 agar hemat memori).
     *
     * @param  array{from?: string|null, to?: string|null, source?: string|null, account_id?: int|null, search?: string}  $filters
     * @return list<list<string|int>>
     */
    public function exportJournals(int $unitId, array $filters): array
    {
        $ids = $this->accounts->ensureDefaults($unitId);
        $rows = [];
        $batch = [];

        $cursor = $this->journalUnionQuery($unitId, $filters, $ids)
            ->orderByDesc('entry_date')
            ->orderByDesc('row_id')
            ->limit(10000)
            ->cursor();

        foreach ($cursor as $item) {
            $batch[] = $item;
            if (count($batch) >= 200) {
                $this->appendExportBatch($rows, $this->presentJournalBatch($unitId, $batch, $ids));
                $batch = [];
            }
        }

        if ($batch !== []) {
            $this->appendExportBatch($rows, $this->presentJournalBatch($unitId, $batch, $ids));
        }

        return $rows;
    }

    /**
     * @param  list<list<string|int>>  $rows
     * @param  list<array<string, mixed>>  $items
     */
    private function appendExportBatch(array &$rows, array $items): void
    {
        foreach ($items as $j) {
            $dateFormatted = substr((string) $j['date'], 8, 2).'/'.substr((string) $j['date'], 5, 2).'/'.substr((string) $j['date'], 0, 4);
            /** @var list<array{account: string, debit: int, credit: int, memo: string|null}> $lines */
            $lines = $j['lines'];
            foreach ($lines as $l) {
                $rows[] = [
                    (string) $j['number'],
                    $dateFormatted,
                    (string) $j['source_label'],
                    (string) $j['description'],
                    $l['account'],
                    $l['debit'],
                    $l['credit'],
                ];
            }
        }
    }

    /**
     * @param  array{from?: string|null, to?: string|null, source?: string|null, account_id?: int|null, search?: string}  $filters
     * @param  array<string, int>  $ids
     */
    private function journalUnionQuery(int $unitId, array $filters, array $ids): QueryBuilder
    {
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $source = $filters['source'] ?? null;
        $accountId = $filters['account_id'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));

        $manualQuery = DB::table('journals')
            ->where('journals.unit_id', $unitId)
            ->when($from !== null, fn (QueryBuilder $q) => $q->whereDate('journals.entry_date', '>=', $from))
            ->when($to !== null, fn (QueryBuilder $q) => $q->whereDate('journals.entry_date', '<=', $to))
            ->when($search !== '', fn (QueryBuilder $q) => $q->where(function (QueryBuilder $i) use ($search): void {
                $i->where('journals.description', 'like', "%{$search}%")
                    ->orWhere('journals.number', 'like', "%{$search}%");
            }))
            ->when($accountId !== null, fn (QueryBuilder $q) => $q->whereExists(function (QueryBuilder $sub) use ($accountId): void {
                $sub->selectRaw('1')
                    ->from('journal_lines')
                    ->whereColumn('journal_lines.journal_id', 'journals.id')
                    ->where('journal_lines.ledger_account_id', $accountId);
            }))
            ->selectRaw("'manual' AS origin, journals.id AS row_id, journals.entry_date AS entry_date");

        $cashQuery = DB::table('cash_entries')
            ->leftJoin('cash_boxes', 'cash_boxes.id', '=', 'cash_entries.cash_box_id')
            ->leftJoin('cash_accounts', 'cash_accounts.id', '=', 'cash_entries.cash_account_id')
            ->where('cash_entries.unit_id', $unitId)
            ->when($from !== null, fn (QueryBuilder $q) => $q->whereDate('cash_entries.entry_date', '>=', $from))
            ->when($to !== null, fn (QueryBuilder $q) => $q->whereDate('cash_entries.entry_date', '<=', $to))
            ->when($search !== '', fn (QueryBuilder $q) => $q->where(function (QueryBuilder $i) use ($search): void {
                $i->where('cash_entries.description', 'like', "%{$search}%")
                    ->orWhere('cash_entries.reference_no', 'like', "%{$search}%");
            }))
            ->when($source !== null && $source !== 'manual', function (QueryBuilder $q) use ($source): void {
                match ($source) {
                    'ppdb' => $q->whereIn('cash_entries.source_type', ['ppdb', 'ppdb_fee', 'ppdb_entrance_fee']),
                    'bos' => $q->whereIn('cash_entries.source_type', ['bos_tranche', 'bos_expense']),
                    'zis' => $q->whereIn('cash_entries.source_type', ['zis_receipt', 'zis_distribution']),
                    'cash_book' => $q->where(fn (QueryBuilder $i) => $i->whereNull('cash_entries.source_type')->orWhere('cash_entries.source_type', 'external_income')),
                    default => $q->where('cash_entries.source_type', $source),
                };
            })
            ->when($accountId !== null, function (QueryBuilder $q) use ($accountId, $ids): void {
                $q->where(function (QueryBuilder $i) use ($accountId, $ids): void {
                    $i->where('cash_boxes.ledger_account_id', $accountId)
                        ->orWhere('cash_accounts.ledger_account_id', $accountId);
                    if (isset($ids['kas']) && $accountId === $ids['kas']) {
                        $i->orWhere(fn (QueryBuilder $n) => $n->whereNull('cash_entries.cash_box_id')->where('cash_entries.cash_box', 'cash'));
                    }
                    if (isset($ids['bank']) && $accountId === $ids['bank']) {
                        $i->orWhere(fn (QueryBuilder $n) => $n->whereNull('cash_entries.cash_box_id')->where('cash_entries.cash_box', '!=', 'cash'));
                    }
                });
            })
            ->selectRaw("'cash_entry' AS origin, cash_entries.id AS row_id, cash_entries.entry_date AS entry_date");

        $base = match (true) {
            $source === 'manual' => $manualQuery,
            $source !== null && $source !== '' => $cashQuery,
            default => $manualQuery->unionAll($cashQuery),
        };

        return DB::query()->fromSub($base, 'combined_journals');
    }

    /**
     * @param  array<int, object>  $items
     * @param  array<string, int>  $ids
     * @return list<array<string, mixed>>
     */
    private function presentJournalBatch(int $unitId, array $items, array $ids): array
    {
        $manualIds = [];
        $cashIds = [];
        $items = array_map(static fn (object $row): array => ['origin' => (string) data_get($row, 'origin'), 'row_id' => (int) data_get($row, 'row_id')], $items);
        foreach ($items as $item) {
            if ($item['origin'] === 'manual') {
                $manualIds[] = (int) $item['row_id'];
            } else {
                $cashIds[] = (int) $item['row_id'];
            }
        }

        $manuals = $manualIds === [] ? collect() : Journal::query()
            ->whereIn('id', $manualIds)
            ->with(['lines' => fn ($q) => $q->orderBy('id'), 'lines.account:id,code,name', 'reversedBy:id,reverses_journal_id,number'])
            ->get()
            ->keyBy('id');

        $cashEntries = $cashIds === [] ? collect() : CashEntry::query()
            ->whereIn('id', $cashIds)
            ->with(['cashBox.ledgerAccount:id,code,name', 'account.ledgerAccount:id,code,name', 'reversedBy:id,reverses_entry_id,reversal_reason'])
            ->get()
            ->keyBy('id');

        $defaultAccounts = LedgerAccount::query()
            ->whereIn('id', array_values($ids))
            ->get(['id', 'code', 'name'])
            ->keyBy('id');

        $out = [];
        foreach ($items as $item) {
            if ($item['origin'] === 'manual') {
                $j = $manuals->get((int) $item['row_id']);
                if (! $j instanceof Journal) {
                    continue;
                }
                $out[] = [
                    'uid' => 'manual-'.$j->id,
                    'id' => $j->id,
                    'origin' => 'manual',
                    'number' => $j->number,
                    'date' => $j->entry_date->toDateString(),
                    'description' => $j->description,
                    'source' => 'manual',
                    'source_label' => self::SOURCE_LABELS['manual'],
                    'total' => (int) $j->lines->sum('debit'),
                    'is_reversal' => $j->reverses_journal_id !== null,
                    'reversed' => $j->reversedBy !== null,
                    'reversal_reason' => $j->reversal_reason,
                    'can_reverse' => $j->reverses_journal_id === null && $j->reversedBy === null,
                    'edit_lines' => $j->lines->map(fn (JournalLine $l): array => [
                        'ledger_account_id' => (string) $l->ledger_account_id,
                        'debit' => $l->debit,
                        'credit' => $l->credit,
                        'memo' => $l->memo,
                    ])->values()->all(),
                    'lines' => $j->lines->map(fn (JournalLine $l): array => [
                        'account' => $l->account->label(),
                        'debit' => $l->debit,
                        'credit' => $l->credit,
                        'memo' => $l->memo,
                    ])->values()->all(),
                ];

                continue;
            }

            $e = $cashEntries->get((int) $item['row_id']);
            if (! $e instanceof CashEntry) {
                continue;
            }

            $boxLedger = $e->cashBox?->ledgerAccount;
            if (! $boxLedger instanceof LedgerAccount) {
                $boxLedger = $e->cashBox !== null
                    ? $this->accounts->ensureCashBoxAccount($e->cashBox)
                    : ($defaultAccounts->get($ids[$e->cash_box === 'cash' ? 'kas' : 'bank'] ?? 0) ?? LedgerAccount::query()->where('unit_id', $unitId)->firstOrFail());
            }

            $accountLedger = $e->account->ledgerAccount ?? $this->accounts->ensureCashAccountLedger($e->account);

            $lines = $e->direction === CashAccount::IN
                ? [
                    ['account' => $boxLedger->label(), 'debit' => $e->amount, 'credit' => 0, 'memo' => null],
                    ['account' => $accountLedger->label(), 'debit' => 0, 'credit' => $e->amount, 'memo' => null],
                ]
                : [
                    ['account' => $accountLedger->label(), 'debit' => $e->amount, 'credit' => 0, 'memo' => null],
                    ['account' => $boxLedger->label(), 'debit' => 0, 'credit' => $e->amount, 'memo' => null],
                ];

            $sourceKey = $e->source_type ?? 'cash_book';
            $number = $e->reference_no ?? sprintf('%s/%s/%06d', $e->direction === CashAccount::IN ? 'BKM' : 'BKK', $e->entry_date->format('Y/m'), $e->id);

            $out[] = [
                'uid' => 'cash-'.$e->id,
                'id' => $e->id,
                'origin' => 'cash_entry',
                'number' => $number,
                'date' => $e->entry_date->toDateString(),
                'description' => $e->description,
                'source' => $sourceKey,
                'source_label' => self::SOURCE_LABELS[$sourceKey] ?? 'Buku Kas',
                'total' => $e->amount,
                'is_reversal' => $e->reverses_entry_id !== null,
                'reversed' => $e->reversedBy !== null,
                'reversal_reason' => $e->reversal_reason ?? $e->reversedBy?->reversal_reason,
                'can_reverse' => false,
                'can_reclassify' => $e->reverses_entry_id === null && $e->reversedBy === null,
                'edit_lines' => $e->direction === CashAccount::IN
                    ? [
                        ['ledger_account_id' => (string) $boxLedger->id, 'debit' => $e->amount, 'credit' => 0, 'memo' => null],
                        ['ledger_account_id' => (string) $accountLedger->id, 'debit' => 0, 'credit' => $e->amount, 'memo' => null],
                    ]
                    : [
                        ['ledger_account_id' => (string) $accountLedger->id, 'debit' => $e->amount, 'credit' => 0, 'memo' => null],
                        ['ledger_account_id' => (string) $boxLedger->id, 'debit' => 0, 'credit' => $e->amount, 'memo' => null],
                    ],
                'lines' => $lines,
            ];
        }

        return $out;
    }
}
