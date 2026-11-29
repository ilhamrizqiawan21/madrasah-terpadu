<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Penyesuaian izin peran yang sudah ada (seeder hanya menambah izin baru):
 * - Guru BK dapat melihat Penilaian Karakter (audit menu BK, 2026-11-29).
 * - Kepala unit tidak lagi meminjam ruangan (audit menu kepala, 2026-11-29).
 */
return new class extends Migration
{
    public function up(): void
    {
        $counselor = Role::query()->where('name', 'bk')->where('guard_name', 'web')->first();
        if ($counselor !== null) {
            $counselor->givePermissionTo(Permission::findOrCreate('attitude.view', 'web'));
        }

        $head = Role::query()->where('name', 'kepala_unit')->where('guard_name', 'web')->first();
        if ($head !== null && $head->hasPermissionTo('rooms.book')) {
            $head->revokePermissionTo('rooms.book');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Izin peran selanjutnya diatur admin lewat Peran & Hak Akses; tidak dikembalikan otomatis.
    }
};
