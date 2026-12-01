<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\LessonSchedule;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use Carbon\CarbonImmutable;

/**
 * Beban mengajar guru per minggu: mapel × kelas yang diajar dan jumlah JP.
 * JP terjadwal dihitung seperti rekap Jadwal Induk (tiap sel jadwal = 1 JP untuk tiap guru di sel,
 * termasuk team teaching). Bila mapel-kelas itu belum dijadwalkan, dipakai target JP di penugasan.
 * Dipakai halaman Beban Mengajar Guru dan draf penggajian (honor = JP/minggu × tarif per JP).
 *
 * @phpstan-type LoadRow array{subject: string, subject_code: string, classroom: string, grade: string, scheduled: int, target: int|null, jp: int}
 * @phpstan-type TeacherLoad array{teacher_id: int, teacher: string, rows: list<LoadRow>, subjects: int, classes: int, jp: int}
 */
final class TeachingLoadService
{
    /**
     * @return list<TeacherLoad>
     */
    public function build(int $unitId, int $academicYearId, ?int $teacherId = null): array
    {
        $classrooms = Classroom::query()
            ->where('unit_id', $unitId)
            ->where('academic_year_id', $academicYearId)
            ->where('is_active', true)
            ->get(['id', 'name', 'grade'])
            ->keyBy('id');

        /** @var array<string, array{teacher_id: int, teacher: string, subject_id: int, subject: string, subject_code: string, classroom_id: int, scheduled: int, target: int|null}> $items */
        $items = [];
        $key = fn (int $teacher, int $subject, int $classroom): string => "{$teacher}:{$subject}:{$classroom}";

        TeachingAssignment::query()
            ->with(['teacher:id,name', 'subject:id,code,name'])
            ->whereIn('classroom_id', $classrooms->keys())
            ->where('academic_year_id', $academicYearId)
            ->when($teacherId !== null, fn ($q) => $q->where('user_id', $teacherId))
            ->get()
            ->each(function (TeachingAssignment $a) use (&$items, $key): void {
                $items[$key($a->user_id, $a->subject_id, $a->classroom_id)] = [
                    'teacher_id' => $a->user_id, 'teacher' => $a->teacher->name,
                    'subject_id' => $a->subject_id, 'subject' => $a->subject->name, 'subject_code' => $a->subject->code,
                    'classroom_id' => $a->classroom_id, 'scheduled' => 0, 'target' => $a->periods_per_week,
                ];
            });

        LessonSchedule::query()
            ->with(['teachers:id,name', 'subject:id,code,name'])
            ->whereIn('classroom_id', $classrooms->keys())
            ->get()
            ->each(function (LessonSchedule $cell) use (&$items, $key, $teacherId): void {
                foreach ($cell->teachers as $teacher) {
                    if ($teacherId !== null && $teacher->id !== $teacherId) {
                        continue;
                    }
                    $k = $key($teacher->id, $cell->subject_id, $cell->classroom_id);
                    $items[$k] ??= [
                        'teacher_id' => $teacher->id, 'teacher' => $teacher->name,
                        'subject_id' => $cell->subject_id, 'subject' => $cell->subject->name, 'subject_code' => $cell->subject->code,
                        'classroom_id' => $cell->classroom_id, 'scheduled' => 0, 'target' => null,
                    ];
                    $items[$k]['scheduled']++;
                }
            });

        /** @var array<int, array{teacher: string, rows: list<LoadRow>, subject_ids: list<int>}> $teachers */
        $teachers = [];
        foreach ($items as $item) {
            $classroom = $classrooms->get($item['classroom_id']);
            if ($classroom === null) {
                continue;
            }
            $teachers[$item['teacher_id']] ??= ['teacher' => $item['teacher'], 'rows' => [], 'subject_ids' => []];
            $teachers[$item['teacher_id']]['rows'][] = [
                'subject' => $item['subject'],
                'subject_code' => $item['subject_code'],
                'classroom' => $classroom->name,
                'grade' => $classroom->grade,
                'scheduled' => $item['scheduled'],
                'target' => $item['target'],
                'jp' => $item['scheduled'] > 0 ? $item['scheduled'] : (int) ($item['target'] ?? 0),
            ];
            $teachers[$item['teacher_id']]['subject_ids'][] = $item['subject_id'];
        }

        $out = [];
        foreach ($teachers as $id => $t) {
            $rows = $t['rows'];
            usort($rows, fn (array $x, array $y): int => [$x['subject'], $x['grade'], $x['classroom']] <=> [$y['subject'], $y['grade'], $y['classroom']]);
            $out[] = [
                'teacher_id' => $id,
                'teacher' => $t['teacher'],
                'rows' => $rows,
                'subjects' => count(array_unique($t['subject_ids'])),
                'classes' => count(array_unique(array_column($rows, 'classroom'))),
                'jp' => array_sum(array_column($rows, 'jp')),
            ];
        }
        usort($out, fn (array $a, array $b): int => strcmp(mb_strtoupper($a['teacher']), mb_strtoupper($b['teacher'])));

        return $out;
    }

    /**
     * JP per minggu tiap guru dirinci per unit (user_id → [kode unit → JP]) untuk bulan gaji:
     * semester yang mencakup bulan itu, atau semester aktif bila tidak ada. Semua unit dihitung,
     * karena guru boleh mengajar di unit lain dari unit profil pegawainya.
     *
     * @return array<int, array<string, int>>
     */
    public function weeklyHoursByUnit(CarbonImmutable $month): array
    {
        $mid = $month->startOfMonth()->addDays(14)->toDateString();
        $year = AcademicYear::query()->whereDate('starts_on', '<=', $mid)->whereDate('ends_on', '>=', $mid)->first()
            ?? AcademicYear::query()->where('is_active', true)->first();
        if ($year === null) {
            return [];
        }

        $hours = [];
        foreach (Unit::query()->orderBy('code')->get(['id', 'code']) as $unit) {
            foreach ($this->build($unit->id, $year->id) as $teacher) {
                $hours[$teacher['teacher_id']][$unit->code] = $teacher['jp'];
            }
        }

        return $hours;
    }

    /**
     * JP per minggu tiap guru (user_id → JP) dari semua unit; guru yang punya penugasan atau
     * sel jadwal selalu muncul, walau JP-nya 0.
     *
     * @return array<int, int>
     */
    public function weeklyHours(CarbonImmutable $month): array
    {
        return array_map(fn (array $perUnit): int => array_sum($perUnit), $this->weeklyHoursByUnit($month));
    }
}
