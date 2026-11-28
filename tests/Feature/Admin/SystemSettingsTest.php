<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function sysSettingUser(RoleEnum $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('admin dapat membuka halaman pengaturan midtrans, whatsapp, cadangan, dan impor data', function (): void {
    Storage::fake('local');
    $admin = sysSettingUser(RoleEnum::Admin);

    $this->actingAs($admin)
        ->get(route('admin.settings.payment-gateway'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/settings/payment-gateway')->has('midtrans'));

    $this->actingAs($admin)
        ->get(route('admin.settings.whatsapp'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/settings/whatsapp')->has('whatsapp'));

    $this->actingAs($admin)
        ->put(route('admin.settings.whatsapp.update'), [
            'enabled' => true,
            'provider' => 'fonnte',
            'endpoint' => 'https://api.fonnte.com/send',
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post(route('admin.settings.backup.store'))
        ->assertRedirect();

    expect(Storage::disk('local')->files('backups'))->toHaveCount(1);

    $this->actingAs($admin)
        ->get(route('admin.settings.backup'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/settings/backup')->has('backups', 1));

    $this->actingAs($admin)
        ->get(route('admin.settings.import'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/settings/import-hub'));
});

test('guru ditolak mengakses pengaturan sistem', function (): void {
    $teacher = sysSettingUser(RoleEnum::Teacher);

    $this->actingAs($teacher)->get(route('admin.settings.payment-gateway'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.settings.whatsapp'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.settings.backup'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.settings.import'))->assertForbidden();
});
