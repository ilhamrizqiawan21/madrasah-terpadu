<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\TeachingAssignment;
use App\Models\User;

/**
 * Cakupan data guru: rombel yang ia ajar (penugasan mengajar) + rombel perwaliannya.
 * Admin, kepala unit, dan guru BK melihat semua (null = tanpa batas).
 */
final class ClassroomScope
{
    /** @return list<int>|null */
    public static function classroomIds(User $user, ?int $academicYearId = null): ?array
    {
        if ($user->hasAnyRole([Role::Admin->value, Role::UnitHead->value, Role::FoundationAdvisor->value, Role::Counselor->value])) {
            return null;
        }

        $academicYearId ??= self::activeYearId();

        $homeroom = Classroom::query()
            ->where('homeroom_teacher_id', $user->id)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->pluck('id')
            ->all();
        $taught = TeachingAssignment::query()
            ->where('user_id', $user->id)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->pluck('classroom_id')
            ->all();

        return array_values(array_unique(array_map('intval', [...$homeroom, ...$taught])));
    }

    /** @return list<int>|null siswa di rombel tercakup pada tahun ajaran tsb. */
    public static function studentIds(User $user, ?int $academicYearId = null): ?array
    {
        $academicYearId ??= self::activeYearId();
        $classroomIds = self::classroomIds($user, $academicYearId);
        if ($classroomIds === null) {
            return null;
        }

        return array_values(Enrollment::query()
            ->whereIn('classroom_id', $classroomIds)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->pluck('student_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->all());
    }

    private static function activeYearId(): ?int
    {
        $id = AcademicYear::query()->where('is_active', true)->value('id');

        return $id === null ? null : (int) $id;
    }
}
