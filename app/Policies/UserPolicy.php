<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Support\UnitScope;

/**
 * Pengelolaan akun staf (T-114). Aturan pengaman (diri sendiri, admin terakhir)
 * ada di StaffUserService agar berlaku juga di luar HTTP.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::UsersManage->value)
            || $actor->can(Permission::UsersView->value);
    }

    public function view(User $actor, User $target): bool
    {
        if (! $this->viewAny($actor)) {
            return false;
        }

        return UnitScope::allows($actor, $target->staffProfile?->unit_id);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::UsersManage->value);
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->can(Permission::UsersManage->value);
    }

    public function updateStatus(User $actor, User $target): bool
    {
        return $actor->can(Permission::UsersManage->value);
    }

    public function resetPassword(User $actor, User $target): bool
    {
        return $actor->can(Permission::UsersManage->value);
    }

    public function delete(User $actor, User $target): bool
    {
        return $actor->can(Permission::UsersManage->value);
    }
}
