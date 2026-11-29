<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Assignment;
use App\Models\User;
use App\Support\ClassroomScope;

class AssignmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::StudentsView->value);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole([Role::Admin->value, Role::Teacher->value]);
    }

    public function update(User $user, Assignment $assignment): bool
    {
        if ($user->hasRole(Role::Admin->value)) {
            return true;
        }

        return $user->hasRole(Role::Teacher->value) && $assignment->teacher_id === $user->id;
    }

    public function delete(User $user, Assignment $assignment): bool
    {
        return $this->update($user, $assignment);
    }

    /** Guru hanya membuka tugas miliknya atau tugas di rombel yang ia ajar/walikan. */
    public function download(User $user, Assignment $assignment): bool
    {
        if (! $user->can(Permission::StudentsView->value)) {
            return false;
        }
        $scope = ClassroomScope::classroomIds($user);

        return $scope === null
            || $assignment->teacher_id === $user->id
            || in_array($assignment->classroom_id, $scope, true);
    }
}
