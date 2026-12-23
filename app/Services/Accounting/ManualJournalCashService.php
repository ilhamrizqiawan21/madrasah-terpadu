<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\CashAccount;
use App\Models\CashBox;
use App\Models\LedgerAccount;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Bagian kas dari jurnal manual (ADR-084). Jurnal yang mendebit/mengkredit akun rekening kas menggerakkan
 * uang sungguhan tetapi tidak tercatat di `cash_entries`; layanan ini membuat saldo rekening, ringkasan
 * beranda, Buku Kas Umum, dan Laporan Arus Kas menghitungnya, sehingga sama dengan Neraca.
 *
 * Aturan: (1) jurnal bertanggal masa depan belum dihitung; (2) jurnal pembalik mengurangi arus jurnal
 * asalnya, bukan menambah arus sebaliknya; (3) perpindahan antar rekening adalah mutasi, bukan masuk/keluar.
 *
 * @phpstan-type FlowItem array{account_id: int, side: 'in'|'out', key: string, amount: int}
 * @phpstan-type BoxFlow array{in: int, out: int, transfer_in: int, transfer_out: int}
 * @phpstan-type Flow array{unit_id: int, date: string, in: int, out: int, transfer: int, items: list<FlowItem>, boxes: array<int, BoxFlow>}
 */
final class ManualJournalCashService
{
    public function __construct(private readonly LedgerAccountService $accounts) {}

    /** Batas tanggal yang dihitung: akhir periode, tetapi tidak pernah melewati hari ini. */
    public static function cutoff(?CarbonImmutable $end = null): string
    {
        $today = CarbonImmutable::now(AppTimezone::name())->toDateString();

        return $end === null ? $today : min($end->toDateString(), $today);
    }

    /**
     * Saldo bersih (debit − kredit) jurnal manual per rekening kas sampai tanggal batas.
     *
     * @return array<int, int> cash_box_id => saldo
     */
    public function balances(?int $unitId = null, ?CarbonImmutable $end = null): array
    {
        $this->linkBoxes($unitId);

        return $this->cashLines($unitId)
            ->whereDate('journals.entry_date', '<=', self::cutoff($end))
            ->groupBy('boxes.box_id')
            ->selectRaw('boxes.box_id AS box_id, SUM(journal_lines.debit) AS debit, SUM(journal_lines.credit) AS credit')
            ->get()
            ->mapWithKeys(fn (object $r): array => [(int) $r->box_id => (int) $r->debit - (int) $r->credit])
            ->all();
    }

    /**
     * Arus kas tiap jurnal manual yang menyentuh rekening, dari $start (null = sejak awal) sampai $end.
     *
     * @return list<Flow>
     */
    public function flows(?int $unitId, ?CarbonImmutable $start, CarbonImmutable $end): array
    {
        $this->linkBoxes($unitId);

        $boxByAccount = $this->boxMap()->pluck('box_id', 'ledger_account_id')->map(fn (mixed $v): int => (int) $v)->all();
        $lines = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->whereIn('journals.id', $this->cashLines($unitId)->select('journals.id'))
            ->when($start !== null, fn (Builder $q) => $q->whereDate('journals.entry_date', '>=', $start?->toDateString()))
            ->whereDate('journals.entry_date', '<=', self::cutoff($end))
            ->orderBy('journals.id')->orderBy('journal_lines.id')
            ->get(['journals.id', 'journals.unit_id', 'journals.entry_date', 'journals.reverses_journal_id', 'journal_lines.ledger_account_id', 'journal_lines.debit', 'journal_lines.credit']);
        if ($lines->isEmpty()) {
            return [];
        }

        $keys = $this->accountKeys(array_values($lines->pluck('ledger_account_id')->unique()->map(fn (mixed $v): int => (int) $v)->all()));

        $flows = [];
        foreach ($lines->groupBy('id') as $journalLines) {
            $first = $journalLines->first();
            if ($first === null) {
                continue;
            }
            // Pembalik dibaca sebagai jurnal asalnya dengan nilai negatif.
            $sign = $first->reverses_journal_id === null ? 1 : -1;
            $boxNet = [];
            $otherNet = [];
            foreach ($journalLines as $l) {
                $accountId = (int) $l->ledger_account_id;
                $net = $sign * ((int) $l->debit - (int) $l->credit);
                if (isset($boxByAccount[$accountId])) {
                    $boxNet[$boxByAccount[$accountId]] = ($boxNet[$boxByAccount[$accountId]] ?? 0) + $net;
                } else {
                    $otherNet[$accountId] = ($otherNet[$accountId] ?? 0) + $net;
                }
            }
            $flows[] = self::flow((int) $first->unit_id, substr((string) $first->entry_date, 0, 10), $sign, $boxNet, $otherNet, $keys);
        }

        return $flows;
    }

    /**
     * Baris Buku Kas Umum: entri `cash_entries` digabung baris jurnal manual pada rekening kas.
     */
    public function cashBookQuery(?int $unitId): Builder
    {
        $entries = DB::table('cash_entries')
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->selectRaw("'entry' AS origin, id AS row_id, unit_id, entry_date, direction, amount, cash_box, description, reference_no, counterparty");

        return DB::query()->fromSub($entries->unionAll($this->movementQuery($unitId)), 'movements');
    }

    /**
     * Baris jurnal manual pada rekening kas, sebentuk dengan `cash_entries`.
     */
    private function movementQuery(?int $unitId): Builder
    {
        $this->linkBoxes($unitId);

        return $this->cashLines($unitId)
            ->whereDate('journals.entry_date', '<=', self::cutoff())
            ->selectRaw("'journal' AS origin, journal_lines.id AS row_id, journals.unit_id AS unit_id, journals.entry_date AS entry_date,
                CASE WHEN journal_lines.debit > 0 THEN 'in' ELSE 'out' END AS direction,
                CASE WHEN journal_lines.debit > 0 THEN journal_lines.debit ELSE journal_lines.credit END AS amount,
                CASE WHEN boxes.kind = 'cash' THEN 'cash' ELSE 'bank' END AS cash_box,
                journals.description AS description, journals.number AS reference_no, NULL AS counterparty");
    }

    /**
     * @param  array<int, int>  $boxNet
     * @param  array<int, int>  $otherNet
     * @param  array<int, array{in: string, out: string}>  $keys
     * @return Flow
     */
    private static function flow(int $unitId, string $date, int $sign, array $boxNet, array $otherNet, array $keys): array
    {
        $received = array_filter($boxNet, fn (int $v): bool => $v > 0);
        $paid = array_map(abs(...), array_filter($boxNet, fn (int $v): bool => $v < 0));
        $transfer = min(array_sum($received), array_sum($paid));
        $transferIn = self::allocate($transfer, $received);
        $transferOut = self::allocate($transfer, $paid);

        $boxes = [];
        foreach ($received as $boxId => $amount) {
            $boxes[$boxId] = ['in' => $sign * ($amount - $transferIn[$boxId]), 'out' => 0, 'transfer_in' => $sign * $transferIn[$boxId], 'transfer_out' => 0];
        }
        foreach ($paid as $boxId => $amount) {
            $boxes[$boxId] = ['in' => 0, 'out' => $sign * ($amount - $transferOut[$boxId]), 'transfer_in' => 0, 'transfer_out' => $sign * $transferOut[$boxId]];
        }

        // Akun lawan: uang masuk berasal dari sisi kredit, uang keluar menuju sisi debit.
        $net = array_sum($boxNet);
        $side = $net >= 0 ? 'in' : 'out';
        $counter = $net >= 0
            ? array_map(abs(...), array_filter($otherNet, fn (int $v): bool => $v < 0))
            : array_filter($otherNet, fn (int $v): bool => $v > 0);
        $items = [];
        foreach ($net === 0 ? [] : self::allocate(abs($net), $counter) as $accountId => $amount) {
            $items[] = ['account_id' => $accountId, 'side' => $side, 'key' => $keys[$accountId][$side], 'amount' => $sign * $amount];
        }

        return [
            'unit_id' => $unitId,
            'date' => $date,
            'in' => $net > 0 ? $sign * $net : 0,
            'out' => $net < 0 ? $sign * -$net : 0,
            'transfer' => $sign * $transfer,
            'items' => $items,
            'boxes' => $boxes,
        ];
    }

    /**
     * Membagi $total menurut bobot; jumlah hasilnya selalu tepat $total.
     *
     * @param  array<int, int>  $weights
     * @return array<int, int>
     */
    private static function allocate(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        if ($sum === $total) {
            return $weights;
        }
        $out = [];
        $cumulative = 0;
        $given = 0;
        foreach ($weights as $id => $weight) {
            $cumulative += $weight;
            $target = $cumulative === $sum ? $total : (int) floor($total * ($cumulative / $sum));
            $out[$id] = $target - $given;
            $given = $target;
        }

        return $out;
    }

    /**
     * Kelompok kartu ringkasan untuk tiap akun lawan, terpisah untuk uang masuk dan uang keluar.
     *
     * @param  list<int>  $accountIds
     * @return array<int, array{in: string, out: string}>
     */
    private function accountKeys(array $accountIds): array
    {
        $system = CashAccount::query()->whereIn('ledger_account_id', $accountIds)->whereNotNull('system_key')
            ->orderBy('id')->pluck('system_key', 'ledger_account_id')->all();

        $keys = [];
        foreach (LedgerAccount::query()->whereIn('id', $accountIds)->get(['id', 'name', 'type', 'system_key']) as $account) {
            $key = (string) ($system[$account->id] ?? $account->system_key ?? '');
            $keys[$account->id] = [
                'in' => match (true) {
                    $key === 'fees', str_starts_with($key, 'fee_') => 'invoices',
                    in_array($key, ['ppdb', 'ppdb_fee', 'ppdb_entrance_fee'], true) => 'ppdb',
                    $key === 'wallet', $key === CashAccount::SYSTEM_WALLET_DEPOSIT => 'wallet',
                    $key === CashAccount::SYSTEM_BOS_INCOME => 'bos',
                    str_starts_with($key, 'zis') => 'zis',
                    $account->type === 'liability' => 'loan',
                    $account->type === 'equity' => 'equity',
                    $account->type === 'asset' => 'asset',
                    default => 'other',
                },
                'out' => match (true) {
                    $key === CashAccount::SYSTEM_PAYROLL => 'payroll',
                    $key === CashAccount::SYSTEM_BOS_EXPENSE => 'bos',
                    str_starts_with($key, 'zis') => 'zis',
                    $key === 'wallet', $key === CashAccount::SYSTEM_WALLET_DEPOSIT => 'operational',
                    $account->type === 'liability' => 'debt',
                    $account->type === 'equity' => 'equity',
                    // Bagan akun tidak membedakan jenis aset; piutang dikenali dari namanya.
                    $account->type === 'asset' => preg_match('/piutang|pinjaman/i', $account->name) === 1 ? 'receivable' : 'asset',
                    default => 'operational',
                },
            ];
        }

        return $keys;
    }

    private function cashLines(?int $unitId): Builder
    {
        return DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->joinSub($this->boxMap(), 'boxes', 'boxes.ledger_account_id', '=', 'journal_lines.ledger_account_id')
            ->when($unitId !== null, fn (Builder $q) => $q->where('journals.unit_id', $unitId));
    }

    /** Satu akun pembukuan = satu rekening, supaya baris jurnal tidak pernah terhitung dua kali. */
    private function boxMap(): Builder
    {
        return DB::table('cash_boxes')->whereNotNull('ledger_account_id')->groupBy('ledger_account_id')
            ->selectRaw('ledger_account_id, MIN(id) AS box_id, MIN(kind) AS kind');
    }

    private function linkBoxes(?int $unitId): void
    {
        CashBox::query()->whereNull('ledger_account_id')->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
            ->get()->each(fn (CashBox $box): LedgerAccount => $this->accounts->ensureCashBoxAccount($box));
    }
}
