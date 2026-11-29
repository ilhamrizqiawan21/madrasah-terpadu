<?php

declare(strict_types=1);

use App\Models\User;

test('rute registrasi publik tidak tersedia', function (): void {
    $this->get('/register')->assertNotFound();
    // POST bisa 405 karena rute halaman situs publik /{slug} (GET) ikut cocok dengan path-nya.
    $status = $this->post('/register', [
        'name' => 'Pengguna Baru',
        'email' => 'baru@example.com',
        'password' => 'password1234',
        'password_confirmation' => 'password1234',
    ])->getStatusCode();

    expect($status)->toBeIn([404, 405])
        ->and(User::query()->where('email', 'baru@example.com')->exists())->toBeFalse();
});

test('pengguna yang belum verifikasi email tetap dapat mengakses aplikasi', function (): void {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('appearance.edit'))
        ->assertOk();
});
