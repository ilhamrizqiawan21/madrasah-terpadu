<?php

declare(strict_types=1);

use App\Enums\ExamStatus;
use App\Enums\Role as RoleEnum;
use App\Models\Exam;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['is_active' => true]);
    $this->admin->assignRole(RoleEnum::Admin->value);
});

test('peran tanpa izin cbt ditolak 403 di bank soal, pantau ujian, dan hasil ujian', function (): void {
    $treasurer = User::factory()->create(['is_active' => true]);
    $treasurer->assignRole(RoleEnum::Treasurer->value);

    $this->actingAs($treasurer)->get(route('admin.cbt.question-bank.index'))->assertForbidden();
    $this->actingAs($treasurer)->get(route('admin.cbt.monitor-overview.index'))->assertForbidden();
    $this->actingAs($treasurer)->get(route('admin.cbt.results-overview.index'))->assertForbidden();
});

test('admin dapat membuka bank soal, pantau ujian, dan hasil ujian lintas ujian', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI', 'is_active' => true]);
    $subject = Subject::query()->create(['unit_id' => $unit->id, 'code' => 'MTK', 'name' => 'Matematika', 'is_active' => true]);

    $exam = Exam::factory()->create([
        'subject_id' => $subject->id,
        'title' => 'PAS Matematika Ganjil',
        'status' => ExamStatus::Running,
        'created_by' => $this->admin->id,
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.cbt.question-bank.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/cbt/overview')
            ->where('mode', 'questions')
            ->where('exams.data.0.title', 'PAS Matematika Ganjil')
        );

    $this->actingAs($this->admin)
        ->get(route('admin.cbt.monitor-overview.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/cbt/overview')
            ->where('mode', 'monitor')
            ->where('exams.data.0.title', 'PAS Matematika Ganjil')
        );

    $this->actingAs($this->admin)
        ->get(route('admin.cbt.results-overview.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/cbt/overview')
            ->where('mode', 'results')
            ->where('exams.data.0.title', 'PAS Matematika Ganjil')
        );
});
