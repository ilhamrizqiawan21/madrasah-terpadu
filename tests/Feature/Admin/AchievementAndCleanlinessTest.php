<?php

declare(strict_types=1);

use App\Enums\BehaviorRecordStatus;
use App\Enums\Feature;
use App\Enums\PointCategory;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\BehaviorRecord;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\PointEntry;
use App\Models\PointRule;
use App\Models\Student;
use App\Models\StudentAchievement;
use App\Models\Unit;
use App\Models\User;
use App\Services\Behavior\AchievementService;
use App\Services\Behavior\CleanlinessService;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    app(FeatureFlags::class)->update([
        Feature::Behavior->value => true,
    ], User::factory()->create());
});

test('prestasi berpoin PRS-* mencatat poin dan mengarsipkan prestasi membatalkan poinnya tanpa menghapus data', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    AcademicYear::factory()->active()->create();
    $student = Student::factory()->for($unit)->create();
    $actor = User::factory()->create(['is_active' => true]);
    $actor->assignRole(RoleEnum::Counselor->value);

    $rule = PointRule::query()->updateOrCreate(
        ['unit_id' => null, 'code' => 'PRS-KAB-1'],
        ['name' => 'Juara 1 Tingkat Kabupaten', 'category' => PointCategory::Achievement, 'points' => 25, 'is_active' => true],
    );

    $service = app(AchievementService::class);
    $achievement = $service->create($actor, [
        'student_id' => $student->id,
        'title' => 'Olimpiade Matematika',
        'level' => 'KAB',
        'rank' => '1',
        'achieved_on' => '2026-11-20',
    ], null);

    expect($achievement->behavior_record_id)->not->toBeNull();
    expect(BehaviorRecord::query()->find($achievement->behavior_record_id)?->point_rule_id)->toBe($rule->id);
    expect((int) PointEntry::query()->where('student_id', $student->id)->sum('delta'))->toBe(25);

    $service->archive($actor, $achievement, 'Salah input juara');

    // Diarsipkan, bukan dihapus: data tetap ada beserta alasan dan pengarsip (ADR-061).
    expect(StudentAchievement::query()->find($achievement->id))->toBeNull();
    $archived = StudentAchievement::onlyTrashed()->findOrFail($achievement->id);
    expect($archived->archive_reason)->toBe('Salah input juara')->and($archived->archived_by)->toBe($actor->id);
    expect(BehaviorRecord::query()->find($achievement->behavior_record_id)?->status)->toBe(BehaviorRecordStatus::Voided);
    expect((int) PointEntry::query()->where('student_id', $student->id)->sum('delta'))->toBe(0);
});

test('kebersihan kelas menghitung peringkat dan memberi poin kelompok sekali per kelas per bulan', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $classroomA = Classroom::factory()->for($unit)->for($year)->create(['name' => '5-A']);
    $classroomB = Classroom::factory()->for($unit)->for($year)->create(['name' => '5-B']);

    $student1 = Student::factory()->for($unit)->create();
    $student2 = Student::factory()->for($unit)->create();
    Enrollment::factory()->create(['student_id' => $student1->id, 'classroom_id' => $classroomA->id, 'academic_year_id' => $year->id]);
    Enrollment::factory()->create(['student_id' => $student2->id, 'classroom_id' => $classroomA->id, 'academic_year_id' => $year->id]);

    $actor = User::factory()->create(['is_active' => true]);
    $actor->assignRole(RoleEnum::Counselor->value);

    PointRule::query()->updateOrCreate(
        ['unit_id' => null, 'code' => CleanlinessService::RULE_TOP],
        ['name' => 'Kelas terbersih bulanan', 'category' => PointCategory::Achievement, 'points' => 10, 'is_active' => true],
    );
    PointRule::query()->updateOrCreate(
        ['unit_id' => null, 'code' => CleanlinessService::RULE_LOW],
        ['name' => 'Kebersihan kelas kurang', 'category' => PointCategory::Violation, 'points' => -5, 'is_active' => true],
    );

    $service = app(CleanlinessService::class);
    $service->saveDay($actor, '2026-11-10', [
        ['classroom_id' => $classroomA->id, 'floor' => 25, 'trash' => 25, 'shelf' => 24, 'arrangement' => 24],
        ['classroom_id' => $classroomB->id, 'floor' => 15, 'trash' => 15, 'shelf' => 15, 'arrangement' => 15],
    ]);

    $ranking = $service->ranking('2026-11');
    expect($ranking)->toHaveCount(2)
        ->and($ranking[0]['classroom_id'])->toBe($classroomA->id)
        ->and($ranking[0]['average'])->toBe(98.0);

    $awarded = $service->award($actor, $classroomA, '2026-11', 'top');
    expect($awarded)->toBe(2);
    expect((int) PointEntry::query()->where('student_id', $student1->id)->sum('delta'))->toBe(10);
    expect((int) PointEntry::query()->where('student_id', $student2->id)->sum('delta'))->toBe(10);

    expect(fn () => $service->award($actor, $classroomA, '2026-11', 'top'))
        ->toThrow(ValidationException::class);
});
