<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\Surah;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function quranMenuUser(RoleEnum $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('admin dapat melihat daftar surat al-quran', function (): void {
    Surah::query()->firstOrCreate(
        ['number' => 114],
        [
            'name_latin' => 'An-Nas',
            'name_arabic' => 'الناس',
            'ayah_count' => 6,
            'juz_start' => 30,
        ],
    );

    $this->actingAs(quranMenuUser(RoleEnum::Admin))
        ->get(route('admin.quran.surahs.index', ['juz' => 30]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/quran/surahs')
            ->has('surahs.data', 1)
            ->where('surahs.data.0.name_latin', 'An-Nas')
        );
});

test('hafalan hadits dan doa membuka halaman setoran dengan kind awal sesuai parameter', function (): void {
    $admin = quranMenuUser(RoleEnum::Admin);

    $this->actingAs($admin)
        ->get(route('admin.quran.index', ['kind' => 'hadith']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/quran/index')
            ->where('initialKind', 'hadith')
        );

    $this->actingAs($admin)
        ->get(route('admin.quran.index', ['kind' => 'prayer']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/quran/index')
            ->where('initialKind', 'prayer')
        );
});

test('pengguna tanpa izin quran.manage ditolak mengakses daftar surat', function (): void {
    $this->actingAs(quranMenuUser(RoleEnum::Guardian))
        ->get(route('admin.quran.surahs.index'))
        ->assertForbidden();
});
