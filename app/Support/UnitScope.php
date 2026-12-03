<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Role;
use App\Models\Unit;
use App\Models\User;

/**
 * Cakupan unit pengguna untuk menu keuangan (ADR-050 butir 8). Satu sumber aturan:
 * admin, pembina yayasan, dan bendahara tanpa unit (bendahara yayasan) melihat semua unit;
 * pengguna lain terikat ke unit profil stafnya, dan tanpa unit tidak mendapat data apa pun.
 */
final class UnitScope
{
    /** Penanda "tidak ada unit": kueri dengan nilai ini tidak mengembalikan baris. */
    public const int NONE = -1;

    /** Unit yang mengikat pengguna, atau null bila boleh melihat semua unit. */
    public static function boundUnitId(User $user): ?int
    {
        if ($user->hasAnyRole([Role::Admin->value, Role::FoundationAdvisor->value])) {
            return null;
        }

        $profileUnitId = $user->staffProfile()->value('unit_id');
        if ($profileUnitId !== null) {
            return (int) $profileUnitId;
        }

        return $user->hasRole(Role::Treasurer->value) ? null : self::NONE;
    }

    public static function allows(User $user, ?int $unitId): bool
    {
        $bound = self::boundUnitId($user);

        return $bound === null || ($unitId !== null && $unitId === $bound);
    }

    /**
     * Pilihan unit aktif yang boleh dilihat pengguna.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function unitOptions(?User $user, bool $withCode = false): array
    {
        $bound = $user instanceof User ? self::boundUnitId($user) : null;

        return array_values(Unit::query()
            ->where('is_active', true)
            ->when($bound !== null, fn ($q) => $q->where('id', $bound))
            ->orderBy('id')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => $withCode ? "{$u->code} — {$u->name}" : $u->name])
            ->all());
    }
}
