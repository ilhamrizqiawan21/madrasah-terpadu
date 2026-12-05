<?php

declare(strict_types=1);

use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\SchoolHoliday;
use App\Models\Unit;
use App\Services\Ppdb\PpdbInterviewCalendar;
use Carbon\CarbonImmutable;

test('jendela wawancara mengikuti contoh tanggal klien dalam WITA', function (string $paid, array $expected, ?string $holiday): void {
    $unit = Unit::factory()->create();
    SchoolHoliday::query()->create([
        'unit_id' => Unit::factory()->create()->id, 'holiday_date' => $expected[0], 'title' => 'Libur unit lain', 'is_day_off' => true,
    ]);
    SchoolHoliday::query()->create([
        'unit_id' => $unit->id, 'holiday_date' => $expected[0], 'title' => 'Acara sekolah', 'is_day_off' => false,
    ]);
    $applicant = new PpdbApplicant;
    $applicant->forceFill(['unit_id' => $unit->id, 'fee_paid_at' => CarbonImmutable::parse($paid.' 23:30', 'Asia/Makassar')]);
    $applicant->setRelation('wave', new PpdbWave);
    $calendar = app(PpdbInterviewCalendar::class);

    if ($holiday !== null) {
        expect(array_map(fn ($day) => $day->toDateString(), $calendar->window($applicant)))->toContain($holiday);
        SchoolHoliday::query()->create(['holiday_date' => $holiday, 'title' => 'Libur semua unit', 'is_day_off' => true]);
    }

    expect(array_map(fn ($day) => $day->toDateString(), $calendar->window($applicant)))->toBe($expected);
})->with([
    ['2026-12-05', ['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'], null],
    ['2026-12-09', ['2026-12-10', '2026-12-11', '2026-12-14', '2026-12-15', '2026-12-16'], null],
    ['2026-12-23', ['2026-12-24', '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31'], '2026-12-25'],
]);

test('jendela dan jam mengikuti pengaturan wawancara gelombang', function (): void {
    $unit = Unit::factory()->create();
    $wave = new PpdbWave;
    $wave->forceFill(['interview_hours' => [1 => ['13:00'], 3 => ['09:00', '10:00']], 'interview_window_days' => 3]);
    $applicant = new PpdbApplicant;
    $applicant->forceFill(['unit_id' => $unit->id, 'fee_paid_at' => CarbonImmutable::parse('2026-12-05 10:00', 'Asia/Makassar')]);
    $applicant->setRelation('wave', $wave);
    $calendar = app(PpdbInterviewCalendar::class);

    // Hanya Senin dan Rabu yang punya jam: 7, 9, 14 Des.
    expect(array_map(fn ($day) => $day->toDateString(), $calendar->window($applicant)))
        ->toBe(['2026-12-07', '2026-12-09', '2026-12-14'])
        ->and($calendar->hours($wave, CarbonImmutable::parse('2026-12-09', 'Asia/Makassar')))->toBe(['09:00', '10:00'])
        ->and($calendar->hours($wave, CarbonImmutable::parse('2026-12-11', 'Asia/Makassar')))->toBe([]);
});
