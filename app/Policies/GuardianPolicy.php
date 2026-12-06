<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Guardian;
use App\Models\User;

/**
 * Pengelolaan wali (T-206). Aturan akun staf bersama ada di GuardianService.
 */
class GuardianPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::GuardiansManage->value)
            || $actor->can(Permission::UsersView->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::GuardiansManage->value);
    }

    public function update(User $actor, Guardian $guardian): bool
    {
        return $actor->can(Permission::GuardiansManage->value);
    }

    public function delete(User $actor, Guardian $guardian): bool
    {
        return $this->update($actor, $guardian);
    }

    public function sendTestNotification(User $actor): bool
    {
        return $actor->hasRole(Role::Admin->value);
    }
}
