<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Enums\LessonPeriodKind;
use App\Models\Classroom;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\LessonScheduleTeacher;
use App\Models\Unit;
use App\Models\User;
use App\Services\Attendance\SchoolCalendarService;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Jam pelajaran dan jadwal mingguan. Guru tidak boleh mengajar dua rombel pada hari & slot yang sama,
 * kecuali rombel paralel yang sengaja digabung dalam satu penyimpanan.
 */
final class LessonScheduleService
{
    public const array DAY_LABELS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    /**
     * Preset jam per jenjang (U-16): [nama, mulai, selesai, jenis]. Jumat dibuat lebih pendek.
     *
     * @var array<string, array{label: string, daily: list<array{0: string, 1: string, 2: string, 3: string}>, friday: list<array{0: string, 1: string, 2: string, 3: string}>}>
     */
    public const array PRESETS = [
        'ra' => [
            'label' => 'RA (30 menit)',
            'daily' => [['JP 1', '07:30', '08:00', 'lesson'], ['JP 2', '08:00', '08:30', 'lesson'], ['Istirahat', '08:30', '09:00', 'break'], ['JP 3', '09:00', '09:30', 'lesson'], ['JP 4', '09:30', '10:00', 'lesson']],
            'friday' => [['JP 1', '07:30', '08:00', 'lesson'], ['JP 2', '08:00', '08:30', 'lesson'], ['Istirahat', '08:30', '09:00', 'break'], ['JP 3', '09:00', '09:30', 'lesson']],
        ],
        'mi' => [
            'label' => 'MI (35 menit)',
            'daily' => [['JP 1', '07:30', '08:05', 'lesson'], ['JP 2', '08:05', '08:40', 'lesson'], ['JP 3', '08:40', '09:15', 'lesson'], ['Istirahat', '09:15', '09:30', 'break'], ['JP 4', '09:30', '10:05', 'lesson'], ['JP 5', '10:05', '10:40', 'lesson'], ['JP 6', '10:40', '11:15', 'lesson'], ['Sholat Zuhur', '11:15', '11:45', 'worship'], ['JP 7', '11:45', '12:20', 'lesson']],
            'friday' => [['JP 1', '07:30', '08:05', 'lesson'], ['JP 2', '08:05', '08:40', 'lesson'], ['JP 3', '08:40', '09:15', 'lesson'], ['Istirahat', '09:15', '09:30', 'break'], ['JP 4', '09:30', '10:05', 'lesson'], ['JP 5', '10:05', '10:40', 'lesson']],
        ],
        'mts' => [
            'label' => 'MTs (40 menit)',
            'daily' => [['JP 1', '07:15', '07:55', 'lesson'], ['JP 2', '07:55', '08:35', 'lesson'], ['JP 3', '08:35', '09:15', 'lesson'], ['Istirahat', '09:15', '09:30', 'break'], ['JP 4', '09:30', '10:10', 'lesson'], ['JP 5', '10:10', '10:50', 'lesson'], ['JP 6', '10:50', '11:30', 'lesson'], ['Sholat Zuhur', '11:30', '12:10', 'worship'], ['JP 7', '12:10', '12:50', 'lesson'], ['JP 8', '12:50', '13:30', 'lesson']],
            'friday' => [['JP 1', '07:15', '07:55', 'lesson'], ['JP 2', '07:55', '08:35', 'lesson'], ['JP 3', '08:35', '09:15', 'lesson'], ['Istirahat', '09:15', '09:30', 'break'], ['JP 4', '09:30', '10:10', 'lesson'], ['JP 5', '10:10', '10:50', 'lesson']],
        ],
    ];

    public function __construct(private readonly AuditLogger $audit, private readonly SchoolCalendarService $calendar) {}

    /**
     * Hari sekolah unit = 1-7 dikurangi hari akhir pekan di Kalender Sekolah (satu sumber dengan presensi).
     *
     * @return array<int, string>
     */
    public function schoolDays(Unit $unit): array
    {
        $weekend = $this->calendar->weekendDaysForUnit($unit);

        return array_filter(self::DAY_LABELS, fn (int $day): bool => ! in_array($day, $weekend, true), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Slot yang berlaku pada satu hari: slot khusus hari itu bila ada, selain itu slot umum.
     *
     * @param  Collection<int, LessonPeriod>  $periods  semua slot satu unit
     * @return Collection<int, LessonPeriod>
     */
    public static function periodsForDay(Collection $periods, int $weekday): Collection
    {
        $specific = $periods->filter(fn (LessonPeriod $p): bool => $p->weekday === $weekday);
        $chosen = $specific->isNotEmpty() ? $specific : $periods->filter(fn (LessonPeriod $p): bool => $p->weekday === null);

        return $chosen->sortBy([['sort_order', 'asc'], ['starts_at', 'asc']])->values();
    }

    /**
     * Mengisi jam pelajaran unit dari preset jenjang. Hanya untuk unit yang belum punya slot sama sekali.
     */
    public function applyPreset(Unit $unit, string $preset, User $actor): int
    {
        $config = self::PRESETS[$preset] ?? throw ValidationException::withMessages(['preset' => 'Preset tidak dikenal.']);

        if (LessonPeriod::query()->where('unit_id', $unit->id)->exists()) {
            throw ValidationException::withMessages(['preset' => 'Unit ini sudah punya jam pelajaran. Preset hanya untuk unit yang masih kosong.']);
        }

        return DB::transaction(function () use ($unit, $preset, $config, $actor): int {
            $count = 0;
            $sets = ['daily' => null];
            if (array_key_exists(5, $this->schoolDays($unit))) {
                $sets['friday'] = 5;
            }
            foreach ($sets as $set => $weekday) {
                foreach ($config[$set] as $order => [$name, $start, $end, $kind]) {
                    LessonPeriod::query()->create([
                        'unit_id' => $unit->id, 'weekday' => $weekday, 'name' => $name, 'starts_at' => $start, 'ends_at' => $end,
                        'kind' => LessonPeriodKind::from($kind), 'sort_order' => $order + 1,
                    ]);
                    $count++;
                }
            }
            $this->audit->record('lesson_period.preset_applied', $unit, null, ['preset' => $preset, 'count' => $count], $actor->id);

            return $count;
        });
    }

    /**
     * Slot hanya bisa diisi mapel bila jenisnya pelajaran, harinya hari sekolah, dan slot itu berlaku di hari itu.
     */
    public function assertPlottable(Unit $unit, int $weekday, LessonPeriod $period): void
    {
        if (! array_key_exists($weekday, $this->schoolDays($unit))) {
            throw ValidationException::withMessages(['weekday' => 'Hari ini bukan hari sekolah unit (atur di Kalender Sekolah).']);
        }
        if ($period->kind !== LessonPeriodKind::Lesson) {
            throw ValidationException::withMessages(['lesson_period_id' => "Slot {$period->name} adalah jam {$period->kind->label()}, tidak bisa diisi mapel."]);
        }
        $applies = self::periodsForDay(LessonPeriod::query()->where('unit_id', $unit->id)->get(), $weekday)->contains('id', $period->id);
        if (! $applies) {
            throw ValidationException::withMessages(['lesson_period_id' => "Slot {$period->name} tidak berlaku pada hari ".self::DAY_LABELS[$weekday].'.']);
        }
    }

    /**
     * @param  array{unit_id: int, weekday: int|null, name: string, starts_at: string, ends_at: string, sort_order: int, kind: LessonPeriodKind}  $data
     */
    public function savePeriod(?LessonPeriod $period, array $data, User $actor): LessonPeriod
    {
        if ($data['starts_at'] >= $data['ends_at']) {
            throw ValidationException::withMessages(['ends_at' => 'Jam selesai harus setelah jam mulai.']);
        }

        return DB::transaction(function () use ($period, $data, $actor): LessonPeriod {
            $before = $period?->only(array_keys($data));
            $period ??= new LessonPeriod;
            $period->fill($data)->save();
            $this->audit->record($before === null ? 'lesson_period.created' : 'lesson_period.updated', $period, $before, $period->only(array_keys($data)), $actor->id);

            return $period;
        });
    }

    public function deletePeriod(LessonPeriod $period, User $actor): void
    {
        if (LessonSchedule::query()->where('lesson_period_id', $period->id)->exists()) {
            throw ValidationException::withMessages(['master' => 'Slot ini masih dipakai jadwal. Kosongkan jadwalnya dulu.']);
        }

        DB::transaction(function () use ($period, $actor): void {
            $this->audit->record('lesson_period.deleted', $period, $period->only(['unit_id', 'name']), null, $actor->id);
            $period->delete();
        });
    }

    /**
     * Mengisi satu sel jadwal untuk rombel utama dan rombel paralel yang digabung.
     * Guru (semua, termasuk team teaching) dan ruang tidak boleh dipakai rombel lain pada hari & slot yang sama.
     *
     * @param  list<int>  $classroomIds
     * @param  list<int>  $teacherIds  guru utama lebih dulu
     */
    public function plot(array $classroomIds, int $weekday, LessonPeriod $period, int $subjectId, array $teacherIds, ?int $roomId, User $actor): void
    {
        $classroomIds = array_values(array_unique($classroomIds));
        $teacherIds = array_values(array_unique($teacherIds));
        if ($teacherIds === []) {
            throw ValidationException::withMessages(['teacher_id' => 'Pilih guru pengampu.']);
        }
        $this->assertPlottable($period->unit, $weekday, $period);

        DB::transaction(function () use ($classroomIds, $weekday, $period, $subjectId, $teacherIds, $roomId, $actor): void {
            $teacherClash = LessonScheduleTeacher::query()
                ->with(['teacher:id,name', 'schedule.classroom:id,name'])
                ->whereIn('user_id', $teacherIds)
                ->where('weekday', $weekday)
                ->where('lesson_period_id', $period->id)
                ->whereHas('schedule', fn ($q) => $q->whereNotIn('classroom_id', $classroomIds))
                ->lockForUpdate()
                ->first();

            if ($teacherClash !== null) {
                throw ValidationException::withMessages([
                    'teacher_id' => "{$teacherClash->teacher->name} sudah mengajar {$teacherClash->schedule->classroom->name} pada hari dan jam yang sama. Gabungkan sebagai kelas paralel bila memang bersamaan.",
                ]);
            }

            if ($roomId !== null) {
                $roomClash = LessonSchedule::query()
                    ->with(['classroom:id,name', 'room:id,name'])
                    ->where('room_id', $roomId)
                    ->where('weekday', $weekday)
                    ->where('lesson_period_id', $period->id)
                    ->whereNotIn('classroom_id', $classroomIds)
                    ->lockForUpdate()
                    ->first();

                if ($roomClash !== null) {
                    throw ValidationException::withMessages([
                        'room_id' => "Ruang {$roomClash->room?->name} sudah dipakai {$roomClash->classroom->name} pada hari dan jam yang sama.",
                    ]);
                }
            }

            foreach ($classroomIds as $classroomId) {
                $cell = LessonSchedule::query()->updateOrCreate(
                    ['classroom_id' => $classroomId, 'weekday' => $weekday, 'lesson_period_id' => $period->id],
                    ['subject_id' => $subjectId, 'teacher_id' => $teacherIds[0], 'room_id' => $roomId],
                );
                LessonScheduleTeacher::query()->where('lesson_schedule_id', $cell->id)->delete();
                foreach ($teacherIds as $teacherId) {
                    LessonScheduleTeacher::query()->create([
                        'lesson_schedule_id' => $cell->id, 'user_id' => $teacherId, 'weekday' => $weekday, 'lesson_period_id' => $period->id,
                    ]);
                }
            }

            $this->audit->record('lesson_schedule.plotted', Classroom::class, null, [
                'classroom_ids' => $classroomIds,
                'weekday' => $weekday,
                'lesson_period_id' => $period->id,
                'subject_id' => $subjectId,
                'teacher_ids' => $teacherIds,
                'room_id' => $roomId,
            ], $actor->id);
        });
    }

    public function clear(Classroom $classroom, int $weekday, LessonPeriod $period, User $actor): void
    {
        DB::transaction(function () use ($classroom, $weekday, $period, $actor): void {
            LessonSchedule::query()
                ->where('classroom_id', $classroom->id)
                ->where('weekday', $weekday)
                ->where('lesson_period_id', $period->id)
                ->delete();

            $this->audit->record('lesson_schedule.cleared', $classroom, null, ['weekday' => $weekday, 'lesson_period_id' => $period->id], $actor->id);
        });
    }
}
