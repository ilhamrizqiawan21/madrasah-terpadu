<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\MemorizationTarget;
use App\Models\User;
use App\Support\UnitScope;

class MemorizationTargetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::QuranManage->value)
            || $user->can(Permission::QuranView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::QuranManage->value);
    }

    public function update(User $user, MemorizationTarget $target): bool
    {
        return $user->can(Permission::QuranManage->value);
    }

    public function toggle(User $user, MemorizationTarget $target): bool
    {
        return $user->can(Permission::QuranManage->value);
    }

    /** Hapus: izin kelola + cakupan unit (data semua unit hanya oleh pengguna tanpa ikatan unit). */
    public function delete(User $user, MemorizationTarget $target): bool
    {
        return $user->can(Permission::QuranManage->value)
            && UnitScope::allows($user, $target->unit_id);
    }
}
