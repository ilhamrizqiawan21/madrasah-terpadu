<?php

declare(strict_types=1);

namespace App\Services\Behavior;

use App\Enums\BehaviorRecordStatus;
use App\Enums\PointAccount;
use App\Enums\PointCategory;
use App\Models\AcademicYear;
use App\Models\BehaviorRecord;
use App\Models\CanteenVoucher;
use App\Models\RewardOffer;
use App\Models\Student;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;

/**
 * Ringkasan poin satu siswa untuk portal siswa dan wali (ADR-061): saldo, perkembangan per bulan,
 * penawaran reward dengan aturan kelayakan yang sama seperti kasir kantin, dan voucher aktif.
 */
final class StudentPointSummaryService
{
    public function __construct(private readonly PointLedgerService $ledger) {}

    /** @return array{violation: int, merit: int, academic_year: string|null} */
    public function balances(Student $student, ?AcademicYear $year): array
    {
        return [
            'violation' => $year === null ? 0 : $this->ledger->balanceFor($student->id, $year->id, PointAccount::Violation),
            'merit' => $year === null ? 0 : $this->ledger->balanceFor($student->id, $year->id, PointAccount::Merit),
            'academic_year' => $year?->label(),
        ];
    }

    /**
     * Poin yang diperoleh per bulan dari catatan perilaku aktif (tanggal kejadian), sejak awal tahun ajaran
     * sampai bulan ini. Penukaran reward tidak dihitung karena bukan perilaku.
     *
     * @return list<array{month: string, merit: int, violation: int}>
     */
    public function monthly(Student $student, ?AcademicYear $year): array
    {
        if ($year === null) {
            return [];
        }
        $now = CarbonImmutable::now(AppTimezone::name());
        $start = $year->starts_on->startOfMonth();
        $end = $year->ends_on->startOfMonth()->min($now->startOfMonth());
        if ($end->lt($start)) {
            return [];
        }

        $months = [];
        for ($month = $start; $month->lte($end); $month = $month->addMonth()) {
            $months[$month->format('Y-m')] = ['month' => $month->format('Y-m'), 'merit' => 0, 'violation' => 0];
        }

        BehaviorRecord::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)
            ->where('status', BehaviorRecordStatus::Active->value)
            ->get(['occurred_on', 'category', 'points'])
            ->each(function (BehaviorRecord $record) use (&$months): void {
                $key = $record->occurred_on->format('Y-m');
                if (isset($months[$key])) {
                    $months[$key][$record->category === PointCategory::Violation ? 'violation' : 'merit'] += abs($record->points);
                }
            });

        return array_values($months);
    }

    /**
     * Penawaran aktif untuk unit siswa. Penawaran kantin layak bila saldo mencapai max(biaya, minimal saldo),
     * sama seperti `RewardRedemptionService::redeemAtCanteen`.
     *
     * @return list<array{id: int, name: string, cost_points: int, voucher_amount: int, voucher_valid_days: int, at_canteen: bool, needed: int, shortfall: int, eligible: bool}>
     */
    public function offers(Student $student, int $merit): array
    {
        return array_values(RewardOffer::query()->active()
            ->where(fn ($q) => $q->where('unit_id', $student->unit_id)->orWhereNull('unit_id'))
            ->where(fn ($q) => $q->whereNull('stock')->orWhere('stock', '>', 0))
            ->orderBy('cost_points')->get()
            ->map(function (RewardOffer $offer) use ($merit): array {
                $needed = $offer->redeem_at_canteen ? max($offer->cost_points, $offer->min_balance) : $offer->cost_points;

                return [
                    'id' => $offer->id,
                    'name' => $offer->name,
                    'cost_points' => $offer->cost_points,
                    'voucher_amount' => $offer->voucher_amount,
                    'voucher_valid_days' => $offer->voucher_valid_days,
                    'at_canteen' => $offer->redeem_at_canteen,
                    'needed' => $needed,
                    'shortfall' => max(0, $needed - $merit),
                    'eligible' => $merit >= $needed,
                ];
            })->all());
    }

    /** @return list<array{id: int, offer_name: string, amount: int, remaining: int, expires_on: string}> */
    public function vouchers(Student $student): array
    {
        $today = CarbonImmutable::now(AppTimezone::name())->toDateString();

        return array_values(CanteenVoucher::query()->with('redemption.offer:id,name')
            ->where('student_id', $student->id)->where('remaining', '>', 0)
            ->whereDate('expires_on', '>=', $today)->orderBy('expires_on')->get()
            ->map(fn (CanteenVoucher $v): array => [
                'id' => $v->id,
                'offer_name' => $v->redemption->offer->name,
                'amount' => $v->amount,
                'remaining' => $v->remaining,
                'expires_on' => $v->expires_on->toDateString(),
            ])->all());
    }
}
