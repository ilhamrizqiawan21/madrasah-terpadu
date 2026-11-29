<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

// Regresi: halaman yang membaca `x.meta.current_page` tampil kosong bila controller mengirim paginator mentah.
test('daftar berhalaman dikirim dalam bentuk data + meta', function (string $route, string $prop): void {
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    app(FeatureFlags::class)->update([
        Feature::Assignments->value => true,
        Feature::Cbt->value => true,
        Feature::ExamEligibility->value => true,
    ], $admin);

    $this->actingAs($admin)->get(route($route))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has("{$prop}.data")->has("{$prop}.meta.current_page")->has("{$prop}.meta.total"));
})->with([
    ['admin.assignments.index', 'assignments'],
    ['admin.cbt.question-bank.index', 'exams'],
    ['admin.cbt.monitor-overview.index', 'exams'],
    ['admin.cbt.results-overview.index', 'exams'],
    ['admin.guest-book.index', 'entries'],
    ['admin.biometric-logs.index', 'logs'],
    ['admin.exam-periods.index', 'periods'],
]);
