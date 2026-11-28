<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\BosExpense;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rincian belanja BOS format SPJ K7 (kuitansi per mata anggaran RKAS), dipakai BKU BOS dan Laporan Kas BOS.
 */
final class BosSpjQuery
{
    /**
     * @param  array{year: int, unit?: int|null, activity?: int|null, from?: string|null, to?: string|null, search?: string}  $f
     * @return list<array{id: int, date: string, receipt: string|null, unit: string, activity: string, vendor: string|null, description: string, amount: int}>
     */
    public function rows(array $f): array
    {
        $search = trim($f['search'] ?? '');

        $expenses = BosExpense::query()->with('activity.tranche.unit:id,name')->whereNull('cancelled_at')
            ->whereHas('activity.tranche', fn (Builder $q) => $q->where('fiscal_year', $f['year'])
                ->when(($f['unit'] ?? null) !== null, fn (Builder $u) => $u->where('unit_id', $f['unit'])))
            ->when(($f['activity'] ?? null) !== null, fn (Builder $q) => $q->where('bos_activity_id', $f['activity']))
            ->when(($f['from'] ?? null) !== null, fn (Builder $q) => $q->where('spent_date', '>=', $f['from']))
            ->when(($f['to'] ?? null) !== null, fn (Builder $q) => $q->where('spent_date', '<', $f['to']))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $i) => $i->whereLike('reference_no', "%{$search}%")
                ->orWhereLike('vendor', "%{$search}%")->orWhereLike('description', "%{$search}%")))
            ->orderBy('spent_date')->orderBy('id')->limit(5000)->get();

        return array_values($expenses->map(fn (BosExpense $e): array => [
            'id' => $e->id, 'date' => $e->spent_date->toDateString(), 'receipt' => $e->reference_no,
            'unit' => $e->activity->tranche->unit->name, 'activity' => $e->activity->label(), 'vendor' => $e->vendor,
            'description' => $e->description, 'amount' => $e->amount,
        ])->all());
    }

    /**
     * Baris tabel ekspor SPJ K7: dikelompokkan per mata anggaran dengan subtotal.
     *
     * @param  list<array{id: int, date: string, receipt: string|null, unit: string, activity: string, vendor: string|null, description: string, amount: int}>  $rows
     * @return list<list<string|int|null>>
     */
    public function exportRows(array $rows): array
    {
        $out = [];
        $total = 0;
        $no = 0;
        foreach (collect($rows)->groupBy('activity') as $activity => $group) {
            $out[] = ['', '', (string) $activity, '', '', null];
            foreach ($group as $r) {
                $out[] = [(string) ++$no, CarbonImmutable::parse($r['date'])->format('d/m/Y'), $r['receipt'] ?? '-', (string) $r['vendor'], $r['description'], $r['amount']];
            }
            $sub = (int) $group->sum('amount');
            $total += $sub;
            $out[] = ['', '', 'Subtotal '.$activity, '', '', $sub];
        }
        $out[] = ['', '', 'JUMLAH', '', '', $total];

        return $out;
    }

    public const array EXPORT_HEADERS = ['No', 'Tanggal', 'No. kuitansi', 'Penyedia / rekanan', 'Uraian barang / jasa', 'Pengeluaran (Rp)'];
}
