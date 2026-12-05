<?php

declare(strict_types=1);

namespace App\Services\Ppdb;

use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\SchoolHoliday;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class PpdbInterviewCalendar
{
    public const TIMEZONE = 'Asia/Makassar';

    /**
     * @param  array<string, true>|null  $holidays
     * @return list<CarbonImmutable>
     */
    public function window(PpdbApplicant $applicant, ?array $holidays = null): array
    {
        if ($applicant->fee_paid_at === null) {
            return [];
        }

        $day = $applicant->fee_paid_at->setTimezone(self::TIMEZONE)->startOfDay()->addDay();
        $holidays ??= $this->holidaysFrom($applicant->unit_id, $day);
        $wave = $applicant->loadMissing('wave')->wave;
        $settings = $wave->interviewSettings();
        if (array_filter($settings['hours']) === []) {
            return [];
        }

        $window = [];
        for (; count($window) < $settings['window_days']; $day = $day->addDay()) {
            if ($this->hours($wave, $day) !== [] && ! isset($holidays[$day->toDateString()])) {
                $window[] = $day;
            }
        }

        return $window;
    }

    /** @return array<string, true> */
    public function holidaysFrom(int $unitId, CarbonImmutable $day): array
    {
        $dates = $this->holidays($unitId)
            ->where('holiday_date', '>=', $day->setTimezone(self::TIMEZONE)->toDateString())
            ->pluck('holiday_date')
            ->map(fn (CarbonImmutable $date): string => $date->toDateString())
            ->all();

        return array_fill_keys($dates, true);
    }

    /** @return list<string> */
    public function hours(PpdbWave $wave, CarbonImmutable $day): array
    {
        return $wave->interviewSettings()['hours'][$day->dayOfWeekIso] ?? [];
    }

    public function startsAt(PpdbApplicant $applicant, string $date, string $time, bool $selfService): CarbonImmutable
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, self::TIMEZONE);
        $wave = $applicant->loadMissing('wave')->wave;
        if (! $day instanceof CarbonImmutable || $day->toDateString() !== $date || $this->hours($wave, $day) === []) {
            throw ValidationException::withMessages(['date' => 'Pilih tanggal pada hari wawancara gelombang ini.']);
        }

        if ($selfService) {
            $inWindow = array_any($this->window($applicant), fn (CarbonImmutable $allowed): bool => $allowed->eq($day));
            if (! $inWindow) {
                throw ValidationException::withMessages(['date' => 'Tanggal wawancara harus berada dalam jendela pemilihan.']);
            }
        } elseif ($this->holidays($applicant->unit_id)->whereDate('holiday_date', $date)->exists()) {
            throw ValidationException::withMessages(['date' => 'Tanggal wawancara tidak boleh pada hari libur.']);
        }

        if (! in_array($time, $this->hours($wave, $day), true)) {
            throw ValidationException::withMessages(['time' => 'Pilih jam wawancara yang tersedia pada tanggal tersebut.']);
        }

        return $day->setTimeFromTimeString($time);
    }

    /** @return Builder<SchoolHoliday> */
    private function holidays(int $unitId): Builder
    {
        return SchoolHoliday::query()->where('is_day_off', true)
            ->where(fn (Builder $query) => $query->where('unit_id', $unitId)->orWhereNull('unit_id'));
    }
}
