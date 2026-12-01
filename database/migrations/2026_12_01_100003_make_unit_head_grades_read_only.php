<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Kepala unit hanya memantau e-rapor (rapor-sts FR-KPL-07): `grades.manage` dicabut,
 * diganti `grades.monitor`. Seeder tidak mengubah izin peran yang sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        $head = Role::query()->where('name', 'kepala_unit')->where('guard_name', 'web')->first();
        if ($head !== null) {
            $head->givePermissionTo(Permission::findOrCreate('grades.monitor', 'web'));
            if ($head->permissions()->where('name', 'grades.manage')->exists()) {
                $head->revokePermissionTo('grades.manage');
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Izin peran selanjutnya diatur admin lewat Peran & Hak Akses; tidak dikembalikan otomatis.
    }
};
