<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\GuestBookEntry;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['is_active' => true]);
    $this->admin->assignRole(RoleEnum::Admin->value);
});

test('peran tanpa izin mengelola presensi ditolak 403 di buku tamu', function (): void {
    $treasurer = User::factory()->create(['is_active' => true]);
    $treasurer->assignRole(RoleEnum::Treasurer->value);

    $this->actingAs($treasurer)
        ->get(route('admin.guest-book.index'))
        ->assertForbidden();
});

test('admin dapat mencatat, mengubah, mencatat jam keluar, dan menghapus buku tamu', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI', 'is_active' => true]);

    $this->actingAs($this->admin)
        ->post(route('admin.guest-book.store'), [
            'unit_id' => $unit->id,
            'visit_date' => '2026-11-28',
            'visitor_name' => 'Budi Santoso',
            'institution' => 'Kemenag Kolaka',
            'phone' => '081234567890',
            'purpose' => 'Monitoring BOS',
            'meet_with' => 'Kepala Madrasah',
            'arrived_at' => '09:00',
        ])
        ->assertRedirect();

    $entry = GuestBookEntry::query()->where('visitor_name', 'Budi Santoso')->firstOrFail();

    // Jam keluar sebelum jam datang ditolak
    $this->actingAs($this->admin)
        ->post(route('admin.guest-book.checkout', $entry), [
            'left_at' => '08:30',
        ])
        ->assertSessionHasErrors('left_at');

    // Jam keluar valid berhasil
    $this->actingAs($this->admin)
        ->post(route('admin.guest-book.checkout', $entry), [
            'left_at' => '10:15',
        ])
        ->assertRedirect();

    expect($entry->fresh()?->left_at)->toBe('10:15');

    $this->actingAs($this->admin)
        ->get(route('admin.guest-book.index', ['search' => 'Kemenag']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/attendance/guest-book')
            ->where('entries.data.0.visitor_name', 'Budi Santoso')
            ->where('entries.data.0.left_at', '10:15')
        );

    $this->actingAs($this->admin)
        ->delete(route('admin.guest-book.destroy', $entry))
        ->assertRedirect();

    expect(GuestBookEntry::query()->count())->toBe(0);
});
