<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Exam;
use App\Models\User;

class ExamPolicy
{
    public function view(User $user, Exam $exam): bool
    {
        if ($user->can(Permission::CbtManage->value) || $user->hasRole(Role::UnitHead->value)) {
            return true;
        }

        if (! $user->can(Permission::CbtView->value)) {
            return false;
        }

        return $exam->isOwnedBy($user);
    }

    public function update(User $user, Exam $exam): bool
    {
        if ($user->can(Permission::CbtManage->value)) {
            return true;
        }

        if (! $user->can(Permission::CbtTeach->value)) {
            return false;
        }

        return $exam->isOwnedBy($user);
    }

    public function delete(User $user, Exam $exam): bool
    {
        return $this->update($user, $exam);
    }
}
