<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Classroom;
use App\Models\User;

/**
 * Akses rapor rombel (ADR-043, alur rapor-sts): wali kelas mengisi kehadiran/catatan,
 * mengunci & membuka kunci kelasnya; pemegang `grades.manage` (operator) untuk semua rombel;
 * pemegang `grades.monitor` (kepala) hanya melihat.
 */
class ClassroomPolicy
{
    public function viewReport(User $user, Classroom $classroom): bool
    {
        return $user->can(Permission::GradesMonitor->value) || $this->manageReport($user, $classroom);
    }

    public function manageReport(User $user, Classroom $classroom): bool
    {
        return $user->can(Permission::GradesManage->value)
            || ($user->can(Permission::GradesView->value) && $classroom->homeroom_teacher_id === $user->id);
    }

    public function unlockReport(User $user, Classroom $classroom): bool
    {
        return $this->manageReport($user, $classroom);
    }
}
