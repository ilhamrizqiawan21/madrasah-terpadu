<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Domain\Attendance\AttendanceClassifier;
use App\Models\StaffAttendance;
use App\Models\StaffAttendancePenalty;
use App\Models\Unit;
use App\Support\AttendanceHours;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Potongan gaji dari presensi pegawai satu bulan memakai aturan Absensi › Denda & Potongan unit
 * (aplikasi lama: "nilai yang diatur otomatis memotong gaji bersih").
 *
 * - Terlambat / pulang cepat: per kejadian, pakai aturan dengan ambang menit tertinggi yang terlampaui
 *   (menit dihitung dari jam absensi unit pada hari itu; toleransi = ambang terendah).
 * - Alpa, izin pribadi, sakit: per hari.
 */
final class AttendanceDeductionCalculator
{
    /**
     * @return array{total: int, late: int, early_leave: int, absent: int, leave: int, sick: int, note: string}
     */
    public function forMonth(int $userId, Unit $unit, CarbonImmutable $period): array
    {
        /** @var Collection<string, Collection<int, StaffAttendancePenalty>> $rules */
        $rules = StaffAttendancePenalty::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->orderBy('min_minutes')
            ->get()
            ->groupBy('kind');

        $counts = ['late' => 0, 'early_leave' => 0, 'absent' => 0, 'leave' => 0, 'sick' => 0];
        $amounts = $counts;

        if ($rules->isEmpty()) {
            return [...$amounts, 'total' => 0, 'note' => ''];
        }

        $rows = StaffAttendance::query()
            ->where('user_id', $userId)
            ->whereNotNull('verified_at')
            ->whereDate('work_date', '>=', $period->startOfMonth()->toDateString())
            ->whereDate('work_date', '<=', $period->endOfMonth()->toDateString())
            ->get();

        $tz = AttendanceClassifier::BUSINESS_TIMEZONE;
        foreach ($rows as $row) {
            $date = CarbonImmutable::parse($row->work_date->toDateString(), $tz);
            $hours = AttendanceHours::forDate($unit->attendance_settings, $date);

            if ($row->status === 'late') {
                $minutes = $row->check_in_at === null ? 0
                    : max(0, (int) $this->at($date, $hours['late_after'])->diffInMinutes($row->check_in_at->setTimezone($tz), false));
                $amount = $this->tiered($rules->get('late'), $minutes);
                if ($amount > 0) {
                    $counts['late']++;
                    $amounts['late'] += $amount;
                }
            }

            if ($row->check_out_at !== null) {
                $early = (int) $row->check_out_at->setTimezone($tz)->diffInMinutes($this->at($date, $hours['check_out_opens_at']), false);
                $amount = $early > 0 ? $this->tiered($rules->get('early_leave'), $early) : 0;
                if ($amount > 0) {
                    $counts['early_leave']++;
                    $amounts['early_leave'] += $amount;
                }
            }

            if (in_array($row->status, ['absent', 'leave', 'sick'], true)) {
                $amount = (int) ($rules->get($row->status)?->max('amount') ?? 0);
                if ($amount > 0) {
                    $counts[$row->status]++;
                    $amounts[$row->status] += $amount;
                }
            }
        }

        $labels = ['late' => 'terlambat', 'early_leave' => 'pulang cepat', 'absent' => 'alpa', 'leave' => 'izin', 'sick' => 'sakit'];
        $parts = [];
        foreach ($counts as $kind => $n) {
            if ($n > 0) {
                $parts[] = "{$n}× {$labels[$kind]}";
            }
        }

        return [...$amounts, 'total' => array_sum($amounts), 'note' => $parts === [] ? '' : 'Potongan absensi otomatis: '.implode(', ', $parts).'.'];
    }

    /**
     * @param  Collection<int, StaffAttendancePenalty>|null  $rules  urut min_minutes naik
     */
    private function tiered(?Collection $rules, int $minutes): int
    {
        $match = $rules?->filter(fn (StaffAttendancePenalty $r): bool => $minutes >= $r->min_minutes)->last();

        return $match === null ? 0 : $match->amount;
    }

    private function at(CarbonImmutable $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($date->toDateString().' '.substr($time, 0, 5), AttendanceClassifier::BUSINESS_TIMEZONE);
    }
}
