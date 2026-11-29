<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;

test('login screen can be rendered', function (): void {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('users can authenticate using the login screen', function (): void {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('users with two factor enabled are redirected to two factor challenge', function (): void {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
    config(['sekolah.security.two_factor_enabled' => true]); // ADR-026: mati secara bawaan

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

test('users can not authenticate with invalid password', function (): void {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('login'));

    $this->assertGuest();
});

test('logout dari halaman Inertia memuat ulang penuh ke halaman masuk, bukan jendela situs publik', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('logout'), [], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('login'));

    $this->assertGuest();
});

test('users are rate limited', function (): void {
    $user = User::factory()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});

test('url tujuan sisa sesi lain hanya dipakai bila pengguna yang masuk berhak membukanya', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $target = route('admin.settings.appearance.edit');

    $teacher = User::factory()->create();
    $teacher->assignRole('guru');
    $this->withSession(['url.intended' => $target])
        ->post(route('login.store'), ['email' => $teacher->email, 'password' => 'password'])
        ->assertRedirect('/dashboard');
    $this->post(route('logout'));

    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->withSession(['url.intended' => $target])
        ->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
        ->assertRedirect($target);
});
