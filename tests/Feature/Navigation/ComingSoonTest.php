<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use App\Support\Navigation;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function soonUser(RoleEnum $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('semua menu sudah dibangun; slug segera PPDB lama kini 404', function (): void {
    $items = collect(Navigation::forUser(soonUser(RoleEnum::Admin)))->flatMap(fn (array $group) => $group['items']);

    expect($items->where('soon', true))->toBeEmpty()
        ->and($items->firstWhere('label', 'Pengaturan PPDB')['href'])->toBe(route('admin.ppdb.waves.index', absolute: false));

    $this->actingAs(soonUser(RoleEnum::Admin))
        ->get(route('admin.soon', ['module' => 'ppdb-pendaftar']))
        ->assertNotFound();
});

test('modul segera yang tidak dikenal menghasilkan 404', function (): void {
    $this->actingAs(soonUser(RoleEnum::Admin))
        ->get(route('admin.soon', ['module' => 'tidak-ada']))
        ->assertNotFound();
});

test('modul segera yang kunci fiturnya mati menghasilkan 404', function (): void {
    $admin = soonUser(RoleEnum::Admin);
    app(FeatureFlags::class)->update([Feature::Wallet->value => false], $admin);

    $this->actingAs($admin)
        ->get(route('admin.soon', ['module' => 'saldo-kantin']))
        ->assertNotFound();
});

test('item menu menandai modul yang belum dibangun dan setiap grup punya ikon', function (): void {
    $groups = Navigation::forUser(soonUser(RoleEnum::Admin));
    $items = collect($groups)->flatMap(fn (array $group) => $group['items']);

    expect(collect($groups)->pluck('icon')->filter()->count())->toBe(count($groups))
        ->and($items->firstWhere('label', 'Siswa')['soon'])->toBeFalse()
        ->and($items->firstWhere('label', 'Pengaturan PPDB')['soon'])->toBeFalse()
        ->and($items->pluck('href')->duplicates())->toBeEmpty();
});

test('label menu tidak ganda dalam satu grup', function (): void {
    foreach (Navigation::forUser(soonUser(RoleEnum::Admin)) as $group) {
        $labels = array_column($group['items'], 'label');

        expect(array_unique($labels))->toHaveCount(count($labels));
    }
});
