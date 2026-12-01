<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\TeachingAssignment;
use App\Models\User;

/**
 * Akses nilai rapor per penugasan mengajar (ADR-043, alur rapor-sts): guru pengampu mengisi,
 * wali kelas rombel itu melihat dan membatalkan kiriman, `grades.manage` (operator) untuk semua,
 * `grades.monitor` (kepala) hanya melihat.
 */
class TeachingAssignmentPolicy
{
    public function viewGrades(User $user, TeachingAssignment $assignment): bool
    {
        if ($user->can(Permission::GradesManage->value) || $user->can(Permission::GradesMonitor->value)) {
            return true;
        }

        return $user->can(Permission::GradesView->value)
            && ($assignment->user_id === $user->id || $this->isHomeroom($user, $assignment));
    }

    public function editGrades(User $user, TeachingAssignment $assignment): bool
    {
        return $user->can(Permission::GradesManage->value)
            || ($user->can(Permission::GradesInput->value) && $assignment->user_id === $user->id);
    }

    /** Batal kirim (FR-NIL-11): wali kelas rombel itu atau operator. */
    public function reopenGrades(User $user, TeachingAssignment $assignment): bool
    {
        return $user->can(Permission::GradesManage->value)
            || ($user->can(Permission::GradesView->value) && $this->isHomeroom($user, $assignment));
    }

    private function isHomeroom(User $user, TeachingAssignment $assignment): bool
    {
        return $assignment->classroom()->where('homeroom_teacher_id', $user->id)->exists();
    }
}
