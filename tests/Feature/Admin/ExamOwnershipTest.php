<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Enums\Semester;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Exam;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);
    app(FeatureFlags::class)->update([Feature::Cbt->value => true], $this->admin);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create(['name' => '2026/2027', 'semester' => Semester::Ganjil]);
    $this->subject = Subject::factory()->for($this->unit)->create(['code' => 'MTK']);
    $this->classA = Classroom::factory()->for($this->unit)->for($year)->create(['name' => '5-A']);
    $this->classB = Classroom::factory()->for($this->unit)->for($year)->create(['name' => '5-B']);
    $this->guruA = User::factory()->create(['name' => 'Guru A']);
    $this->guruB = User::factory()->create(['name' => 'Guru B']);
    foreach ([[$this->guruA, $this->classA], [$this->guruB, $this->classB]] as [$g, $c]) {
        $g->assignRole(RoleEnum::Teacher->value);
        TeachingAssignment::factory()->for($g, 'teacher')->for($this->subject)->for($c)->for($year)->create();
    }
});

function ownershipPayload(int $subjectId, array $classIds, array $extra = []): array
{
    return [
        'subject_id' => $subjectId, 'title' => 'PTS', 'grade' => '5', 'classroom_ids' => $classIds,
        'opens_at' => '2026-12-01 07:30', 'closes_at' => '2026-12-01 10:00', 'duration_minutes' => 90,
        'shuffle_questions' => true, 'shuffle_options' => true,
        'weights' => ['mcq' => 2, 'matching' => 2, 'essay_paper' => 4],
        'violation_limit' => 3, 'device_modes' => ['lab'], 'show_result_to_guardian' => false, ...$extra,
    ];
}

test('ujian buatan guru otomatis miliknya dan tidak terlihat guru lain walau mapelnya sama', function (): void {
    $this->actingAs($this->guruA)->post(route('admin.cbt.exams.store'), ownershipPayload($this->subject->id, [$this->classA->id], ['title' => 'Kuis A']))
        ->assertSessionHasNoErrors();
    $exam = Exam::query()->sole();
    expect($exam->teacher_id)->toBe($this->guruA->id);

    $this->actingAs($this->guruB)->get(route('admin.cbt.exams.index', ['unit_id' => $this->unit->id]))
        ->assertInertia(fn (Assert $page) => $page->has('exams.data', 0));
    $this->actingAs($this->guruB)->get(route('admin.cbt.questions.index', $exam))->assertNotFound();
});

test('admin menetapkan guru pengampu atau menjalankan sendiri; pengampu harus mengajar rombelnya', function (): void {
    $this->actingAs($this->admin)->post(route('admin.cbt.exams.store'), ownershipPayload($this->subject->id, [$this->classA->id], ['teacher_id' => $this->guruB->id]))
        ->assertSessionHasErrors('teacher_id');

    $this->actingAs($this->admin)->post(route('admin.cbt.exams.store'), ownershipPayload($this->subject->id, [$this->classB->id], ['title' => 'Untuk B', 'teacher_id' => $this->guruB->id]))
        ->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('admin.cbt.exams.store'), ownershipPayload($this->subject->id, [$this->classA->id, $this->classB->id], ['title' => 'PAS bersama']))
        ->assertSessionHasNoErrors();

    expect(Exam::query()->where('title', 'Untuk B')->value('teacher_id'))->toBe($this->guruB->id)
        ->and(Exam::query()->where('title', 'PAS bersama')->value('teacher_id'))->toBeNull();

    $this->actingAs($this->guruB)->get(route('admin.cbt.exams.index', ['unit_id' => $this->unit->id]))
        ->assertInertia(fn (Assert $page) => $page->has('exams.data', 1)->where('exams.data.0.title', 'Untuk B'));
    $this->actingAs($this->guruA)->get(route('admin.cbt.exams.index', ['unit_id' => $this->unit->id]))
        ->assertInertia(fn (Assert $page) => $page->has('exams.data', 0));
    $this->actingAs($this->admin)->get(route('admin.cbt.exams.index', ['unit_id' => $this->unit->id]))
        ->assertInertia(fn (Assert $page) => $page->has('exams.data', 2)->where('canAssignTeacher', true));
});
