<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\DisciplineThreshold;
use App\Models\User;
use App\Support\UnitScope;

class DisciplineThresholdPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ThresholdsManage->value)
            || $user->can(Permission::BehaviorView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ThresholdsManage->value);
    }

    public function update(User $user, DisciplineThreshold $threshold): bool
    {
        return $user->can(Permission::ThresholdsManage->value);
    }

    public function toggle(User $user, DisciplineThreshold $threshold): bool
    {
        return $user->can(Permission::ThresholdsManage->value);
    }

    /** Hapus: izin kelola + cakupan unit (data semua unit hanya oleh pengguna tanpa ikatan unit). */
    public function delete(User $user, DisciplineThreshold $threshold): bool
    {
        return $user->can(Permission::ThresholdsManage->value)
            && UnitScope::allows($user, $threshold->unit_id);
    }
}
