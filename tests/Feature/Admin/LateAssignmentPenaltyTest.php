<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\PointCategory;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\BehaviorRecord;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\PointRule;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\Elearning\AssignmentSubmissionService;
use App\Services\Features\FeatureFlags;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');
    $actor = User::factory()->create();
    app(FeatureFlags::class)->update([
        Feature::Behavior->value => true,
        Feature::Assignments->value => true,
    ], $actor);
});

test('pengumpulan tugas terlambat memotong poin bertingkat TGS-TELAT, TGS-TELAT-2, TGS-TELAT-3 sekali per tugas', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '4-A']);
    $subject = Subject::query()->create(['unit_id' => $unit->id, 'code' => 'BIN', 'name' => 'Bahasa Indonesia', 'is_active' => true]);

    $teacher = User::factory()->create(['is_active' => true]);
    $teacher->assignRole(RoleEnum::Teacher->value);
    $guardianUser = User::factory()->create(['is_active' => true]);
    $guardianUser->assignRole(RoleEnum::Guardian->value);

    $student = Student::factory()->for($unit)->create();
    Enrollment::factory()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
    ]);

    $rule1 = PointRule::query()->updateOrCreate(
        ['unit_id' => null, 'code' => 'TGS-TELAT'],
        ['name' => 'Tugas terlambat ≤ 1 hari', 'category' => PointCategory::Violation, 'points' => -5, 'is_active' => true],
    );
    $rule2 = PointRule::query()->updateOrCreate(
        ['unit_id' => null, 'code' => 'TGS-TELAT-2'],
        ['name' => 'Tugas terlambat 2–3 hari', 'category' => PointCategory::Violation, 'points' => -10, 'is_active' => true],
    );
    $rule3 = PointRule::query()->updateOrCreate(
        ['unit_id' => null, 'code' => 'TGS-TELAT-3'],
        ['name' => 'Tugas terlambat > 3 hari', 'category' => PointCategory::Violation, 'points' => -15, 'is_active' => true],
    );

    $service = app(AssignmentSubmissionService::class);
    $dueAt = CarbonImmutable::parse('2026-12-01 08:00:00', 'Asia/Makassar');

    $makeAssignment = fn (string $title): Assignment => Assignment::query()->create([
        'classroom_id' => $classroom->id,
        'subject_id' => $subject->id,
        'teacher_id' => $teacher->id,
        'title' => $title,
        'due_at' => $dueAt,
    ]);

    // 1. Tepat waktu -> tanpa potongan poin
    $onTime = $makeAssignment('Tugas Tepat Waktu');
    $this->travelTo($dueAt->subHours(2));
    $subOnTime = $service->submit($onTime, $student, null, 'Selesai', $guardianUser);
    expect($subOnTime->late_behavior_record_id)->toBeNull();
    expect(BehaviorRecord::query()->count())->toBe(0);

    // 2. Terlambat 10 jam -> TGS-TELAT, kirim ulang tidak memotong lagi
    $late1 = $makeAssignment('Tugas Telat 1 Hari');
    $this->travelTo($dueAt->addHours(10));
    $sub1 = $service->submit($late1, $student, UploadedFile::fake()->create('jawab1.pdf', 100, 'application/pdf'), 'Maaf telat', $guardianUser);
    expect($sub1->late_behavior_record_id)->not->toBeNull();
    expect(BehaviorRecord::query()->find($sub1->late_behavior_record_id)?->point_rule_id)->toBe($rule1->id);

    $this->travelTo($dueAt->addDays(4));
    $sub1Retry = $service->submit($late1, $student, null, 'Revisi', $guardianUser);
    expect($sub1Retry->late_behavior_record_id)->toBe($sub1->late_behavior_record_id);
    expect(BehaviorRecord::query()->where('student_id', $student->id)->count())->toBe(1);

    // 3. Terlambat 48 jam -> TGS-TELAT-2
    $late2 = $makeAssignment('Tugas Telat 2 Hari');
    $this->travelTo($dueAt->addHours(48));
    $sub2 = $service->submit($late2, $student, null, 'Kumpul', $guardianUser);
    expect(BehaviorRecord::query()->find($sub2->late_behavior_record_id)?->point_rule_id)->toBe($rule2->id);

    // 4. Terlambat 96 jam -> TGS-TELAT-3
    $late3 = $makeAssignment('Tugas Telat 4 Hari');
    $this->travelTo($dueAt->addHours(96));
    $sub3 = $service->submit($late3, $student, null, 'Kumpul', $guardianUser);
    expect(BehaviorRecord::query()->find($sub3->late_behavior_record_id)?->point_rule_id)->toBe($rule3->id);
});
