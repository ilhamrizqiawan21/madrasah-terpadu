<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Demo\AcademicAndUsersDemoSeeder;
use Database\Seeders\Demo\ElearningAndAttendanceDemoSeeder;
use Database\Seeders\Demo\FinanceFacilitiesAndPpdbDemoSeeder;
use Database\Seeders\Demo\StudentAffairsAndDormitoryDemoSeeder;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Seeder data demo lengkap untuk seluruh menu aplikasi (non-produksi).
 * Aman dijalankan berulang (idempoten).
 */
class SuperDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('SuperDemoSeeder dilarang berjalan di lingkungan produksi.');
        }

        $this->call([
            ProductionSeeder::class,
            RubricSeeder::class,
            PointRuleSeeder::class,
            DemoSeeder::class,
            WebsiteDemoSeeder::class,
            AcademicAndUsersDemoSeeder::class,
            ElearningAndAttendanceDemoSeeder::class,
            StudentAffairsAndDormitoryDemoSeeder::class,
            FinanceFacilitiesAndPpdbDemoSeeder::class,
        ]);
    }
}
