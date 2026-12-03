<?php

declare(strict_types=1);

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(RolesAndPermissionsSeeder::class)->run();
    }

    public function down(): void
    {
        // Peran dan izin tetap dipertahankan.
    }
};
