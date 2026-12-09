<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\Role;
use App\Models\Classroom;
use App\Models\StaffAllowance;
use App\Models\StaffProfile;
use App\Models\User;
use App\Support\AppTimezone;
use App\Support\AppUrl;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class StaffUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $roles = [];

        foreach ($this->getRoleNames() as $roleName) {
            $enum = Role::tryFrom($roleName);

            if ($enum !== null && $enum !== Role::Guardian) {
                $roles[] = ['value' => $enum->value, 'label' => $enum->label()];
            }
        }

        $profile = $this->relationLoaded('staffProfile') ? $this->staffProfile : null;
        $homerooms = $this->relationLoaded('homeroomClassrooms')
            ? $this->homeroomClassrooms->map(fn (Classroom $classroom): string => "{$classroom->unit->code} · {$classroom->name}")->values()->all()
            : [];
        $actor = $request->user();
        $canManage = $actor instanceof User && $actor->can('create', User::class);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'phone' => $this->phone,
            'guardian_whatsapp_allowed' => $this->guardian_whatsapp_allowed,
            'email' => $this->email,
            'is_active' => $this->is_active,
            'roles' => $roles,
            'profile' => $profile !== null ? [
                'unit_id' => $profile->unit_id,
                'unit_code' => $profile->unit?->code,
                'nip' => $profile->nip,
                'position' => $profile->position,
                'title_prefix' => $profile->title_prefix,
                'title_suffix' => $profile->title_suffix,
                'nik' => $canManage ? $profile->nik : null,
                'nuptk' => $canManage ? $profile->nuptk : null,
                'gender' => $profile->gender,
                'birth_place' => $canManage ? $profile->birth_place : null,
                'birth_date' => $canManage ? $profile->birth_date?->toDateString() : null,
                'address' => $canManage ? $profile->address : null,
                'assignment_type' => $profile->assignment_type?->value,
                'assignment_label' => $profile->assignment_type?->label(),
                'employment_status' => $profile->employment_status?->value,
                'employment_label' => $profile->employment_status?->shortLabel(),
                'base_salary' => $canManage ? $profile->base_salary : null,
                'allowance' => $canManage ? $profile->allowance : null,
                'hourly_rate' => $canManage ? $profile->hourly_rate : null,
                'allowance_type_ids' => $canManage && $profile->relationLoaded('allowances') ? $this->currentAllowanceIds($profile) : [],
                'photo_url' => $profile->photo_path !== null ? AppUrl::routePath('admin.users.photo', $this->id) : null,
            ] : null,
            'homeroom_classrooms' => $homerooms,
            'two_factor_enabled' => $this->two_factor_confirmed_at !== null,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'is_self' => $request->user()?->id === $this->id,
        ];
    }

    /**
     * @return list<int>
     */
    private function currentAllowanceIds(StaffProfile $profile): array
    {
        $today = CarbonImmutable::now(AppTimezone::name())->toDateString();

        return array_values($profile->allowances->filter(fn (StaffAllowance $a): bool => $a->starts_on->toDateString() <= $today
            && ($a->ends_on === null || $a->ends_on->toDateString() >= $today))
            ->pluck('allowance_type_id')->map(fn (mixed $id): int => (int) $id)->unique()->all());
    }
}
