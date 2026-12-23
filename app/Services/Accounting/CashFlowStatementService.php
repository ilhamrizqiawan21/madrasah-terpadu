<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\CashAccount;
use App\Models\LedgerAccount;
use Illuminate\Support\Collection;

/**
 * Menyusun Laporan Arus Kas menurut aktivitas operasi, investasi, dan pendanaan (ADR-086, format klien).
 * Hanya mengelompokkan angka yang sudah dihitung; Buku Kas dan jurnal manual pada akun yang sama jadi satu baris.
 *
 * @phpstan-import-type Flow from ManualJournalCashService
 *
 * @phpstan-type Line array{name: string, amount: int}
 * @phpstan-type Section array{key: string, title: string, receipts: list<Line>, payments: list<Line>, receipts_total: int, payments_total: int, net: int}
 */
final class CashFlowStatementService
{
    private const array SECTIONS = [
        'operating' => 'Arus kas dari aktivitas operasi',
        'investing' => 'Arus kas dari aktivitas investasi',
        'financing' => 'Arus kas dari aktivitas pendanaan',
    ];

    /**
     * @param  array<int, int>  $cashNet  id pos kas => masuk − keluar
     * @param  list<Flow>  $manualFlows
     * @return list<Section>
     */
    public function build(array $cashNet, array $manualFlows, bool $withUnit): array
    {
        $manual = [];
        foreach ($manualFlows as $flow) {
            foreach ($flow['items'] as $item) {
                $manual[$item['account_id']][$item['side']] = ($manual[$item['account_id']][$item['side']] ?? 0) + $item['amount'];
            }
        }

        $posts = CashAccount::query()->whereIn('id', array_keys($cashNet))->with('unit:id,code')->get()->keyBy('id');
        $ledgers = LedgerAccount::query()
            ->whereIn('id', [...array_keys($manual), ...$posts->pluck('ledger_account_id')->filter()->all()])
            ->with('unit:id,code')->get()->keyBy('id');
        /** @var Collection<int, string> $systemKeys */
        $systemKeys = CashAccount::query()->whereIn('ledger_account_id', $ledgers->keys())->whereNotNull('system_key')
            ->pluck('system_key', 'ledger_account_id');

        /** @var array<string, array{section: string, side: string, name: string, rank: int, code: string, amount: int}> $rows */
        $rows = [];
        $add = function (string $key, string $side, string $type, ?string $system, string $name, string $code, string $unit, int $amount) use (&$rows, $withUnit): void {
            $section = self::section($type, $name, $system);
            $rows["{$key}|{$side}"] ??= [
                'section' => $section, 'side' => $side, 'rank' => self::rank($type, $side, $name, $system), 'code' => $code, 'amount' => 0,
                'name' => self::describe($section, $type, $side, $name).($withUnit ? " ({$unit})" : ''),
            ];
            $rows["{$key}|{$side}"]['amount'] += $amount;
        };

        foreach ($cashNet as $id => $net) {
            $post = $posts[$id];
            $ledger = $post->ledger_account_id === null ? null : ($ledgers[$post->ledger_account_id] ?? null);
            // Koreksi mengurangi posnya sendiri: pendapatan = masuk − keluar, pengeluaran = keluar − masuk.
            $side = $post->direction === CashAccount::IN ? 'in' : 'out';
            $add(
                $ledger === null ? "pos:{$id}" : "akun:{$ledger->id}", $side,
                $post->ledger_type ?? CashAccount::defaultLedgerType($post->direction, $post->system_key), $post->system_key,
                $post->name, $ledger->code ?? '9-999', $post->unit->code, $side === 'in' ? $net : -$net,
            );
        }
        foreach ($manual as $id => $sides) {
            $ledger = $ledgers[$id];
            // Uang kembali atas suatu beban mengurangi beban itu, bukan menjadi penerimaan.
            if ($ledger->type === 'expense') {
                $sides = ['out' => ($sides['out'] ?? 0) - ($sides['in'] ?? 0)];
            }
            foreach ($sides as $side => $amount) {
                $add("akun:{$id}", $side, $ledger->type, $systemKeys[$id] ?? null, $ledger->name, $ledger->code, $ledger->unit->code, $amount);
            }
        }

        $rows = array_filter($rows, fn (array $r): bool => $r['amount'] !== 0);
        uasort($rows, fn (array $a, array $b): int => [$a['rank'], $a['code'], $a['name']] <=> [$b['rank'], $b['code'], $b['name']]);

        $sections = [];
        foreach (self::SECTIONS as $key => $title) {
            $lines = fn (string $side): array => array_values(array_map(
                fn (array $r): array => ['name' => $r['name'], 'amount' => $r['amount']],
                array_filter($rows, fn (array $r): bool => $r['section'] === $key && $r['side'] === $side),
            ));
            $receipts = $lines('in');
            $payments = $lines('out');
            $in = array_sum(array_column($receipts, 'amount'));
            $out = array_sum(array_column($payments, 'amount'));
            $sections[] = [
                'key' => $key, 'title' => $title, 'receipts' => $receipts, 'payments' => $payments,
                'receipts_total' => $in, 'payments_total' => $out, 'net' => $in - $out,
            ];
        }

        return $sections;
    }

    private static function section(string $type, string $name, ?string $systemKey): string
    {
        return match (true) {
            // Klien mencatat pembangunan dan peralatan sebagai beban, tetapi menyajikannya sebagai investasi.
            $type === 'expense' => preg_match('/pembangunan|peralatan/i', $name) === 1 ? 'investing' : 'operating',
            // Contoh klien menaruh "piutang unit RA" di pengeluaran operasi, bukan investasi/pendanaan.
            $type === 'asset' => self::isReceivable($name) ? 'operating' : 'investing',
            // Titipan (saldo kantin, ZIS) berjenis kewajiban tetapi bukan pinjaman.
            $type === 'liability' => $systemKey === null ? 'financing' : 'operating',
            $type === 'equity' => 'financing',
            default => 'operating',
        };
    }

    private static function describe(string $section, string $type, string $side, string $name): string
    {
        return match (true) {
            $section === 'financing' && $type === 'liability' && $side === 'in' && str_starts_with(mb_strtolower($name), 'pinjaman') => $name,
            $section === 'financing' && $type === 'liability' => ($side === 'in' ? 'Penerimaan pinjaman' : 'Pengembalian pinjaman')." · {$name}",
            $section === 'operating' && $type === 'asset' => $side === 'in' ? "Penerimaan kembali · {$name}" : $name,
            $section === 'investing' && $type === 'asset' => ($side === 'in' ? 'Pelepasan aset' : 'Pembelian aset')." · {$name}",
            default => $name,
        };
    }

    /** Urutan contoh klien: belanja BOS pertama, lain-lain di akhir, lalu piutang; selebihnya menurut kode akun. */
    private static function rank(string $type, string $side, string $name, ?string $systemKey): int
    {
        return match (true) {
            $type === 'asset' && self::isReceivable($name) => 3,
            preg_match('/lain\s*-?\s*lain/i', $name) === 1 => 2,
            $side === 'out' && $systemKey === CashAccount::SYSTEM_BOS_EXPENSE => 0,
            default => 1,
        };
    }

    private static function isReceivable(string $name): bool
    {
        return preg_match('/piutang|pinjaman/i', $name) === 1;
    }
}
