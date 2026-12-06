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

test('hafalan hadits dan doa membuka halaman setoran dengan kind awal dan lockedKind sesuai parameter', function (): void {
    $admin = quranMenuUser(RoleEnum::Admin);

    $this->actingAs($admin)
        ->get(route('admin.quran.index', ['kind' => 'hadith']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/quran/index')
            ->where('initialKind', 'hadith')
            ->where('lockedKind', 'hadith')
        );

    $this->actingAs($admin)
        ->get(route('admin.quran.index', ['kind' => 'prayer']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/quran/index')
            ->where('initialKind', 'prayer')
            ->where('lockedKind', 'prayer')
        );

    $this->actingAs($admin)
        ->get(route('admin.quran.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/quran/index')
            ->where('initialKind', 'quran')
            ->where('lockedKind', null)
        );
});

test('daftar hadits dan daftar doa mengirim filter kind terpisah', function (): void {
    $admin = quranMenuUser(RoleEnum::Admin);

    $this->actingAs($admin)
        ->get(route('admin.quran.materials.index', ['kind' => 'hadith']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/quran/materials')
            ->where('filters.kind', 'hadith')
        );

    $this->actingAs($admin)
        ->get(route('admin.quran.materials.index', ['kind' => 'prayer']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/quran/materials')
            ->where('filters.kind', 'prayer')
        );
});

test('pengguna tanpa izin quran.manage ditolak mengakses daftar surat', function (): void {
    $this->actingAs(quranMenuUser(RoleEnum::Guardian))
        ->get(route('admin.quran.surahs.index'))
        ->assertForbidden();
});
