<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

test('halaman depan adalah situs sekolah dengan tautan masuk ke aplikasi', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertViewIs('site.home')
        ->assertSee(route('login'), false)
        ->assertSee('Hari ini di', false);
});

test('pengguna yang sudah masuk melihat tautan kembali ke aplikasi', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $guardian = User::factory()->create();
    $guardian->assignRole(Role::Guardian->value);

    $this->actingAs($guardian)
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Buka aplikasi');
});
