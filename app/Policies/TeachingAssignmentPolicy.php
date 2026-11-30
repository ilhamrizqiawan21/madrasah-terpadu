<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\TeachingAssignment;
use App\Models\User;

/**
 * Akses nilai rapor per penugasan mengajar (ADR-043): guru pengampu mengisi, wali kelas
 * rombel itu melihat, pemegang `grades.manage` melihat/mengubah semua dan membuka kiriman.
 */
class TeachingAssignmentPolicy
{
    public function viewGrades(User $user, TeachingAssignment $assignment): bool
    {
        if ($user->can(Permission::GradesManage->value)) {
            return true;
        }

        return $user->can(Permission::GradesView->value)
            && ($assignment->user_id === $user->id || $assignment->classroom()->where('homeroom_teacher_id', $user->id)->exists());
    }

    public function editGrades(User $user, TeachingAssignment $assignment): bool
    {
        return $user->can(Permission::GradesManage->value)
            || ($user->can(Permission::GradesInput->value) && $assignment->user_id === $user->id);
    }

    public function reopenGrades(User $user, TeachingAssignment $assignment): bool
    {
        return $user->can(Permission::GradesManage->value);
    }
}
