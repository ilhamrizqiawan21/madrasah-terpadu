<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Classroom;
use App\Models\User;

/**
 * Akses rapor rombel (ADR-043): wali kelas mengisi kehadiran/catatan dan mengunci,
 * pemegang `grades.manage` melihat semua rombel dan membuka kunci.
 */
class ClassroomPolicy
{
    public function manageReport(User $user, Classroom $classroom): bool
    {
        return $user->can(Permission::GradesManage->value)
            || ($user->can(Permission::GradesView->value) && $classroom->homeroom_teacher_id === $user->id);
    }

    public function unlockReport(User $user, Classroom $classroom): bool
    {
        return $user->can(Permission::GradesManage->value);
    }
}
