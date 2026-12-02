<?php

declare(strict_types=1);

use App\Enums\PointSeverity;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\BehaviorRecord;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\CounselingDemoSeeder;
use Database\Seeders\PointRuleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

test('CounselingDemoSeeder idempoten dan mengisi contoh 3 tingkat keparahan lintas 2 bulan', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(PointRuleSeeder::class);

    $unit = Unit::factory()->create(['id' => 1, 'code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '1-A']);

    $counselor = User::factory()->create(['username' => (string) config('sekolah.demo.counselor')]);
    $counselor->assignRole(Role::Counselor->value);

    foreach (range(1, 3) as $i) {
        $student = Student::factory()->for($unit)->create(['name' => "Siswa Demo {$i}"]);
        Enrollment::factory()->create([
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
        ]);
    }

    $this->seed(CounselingDemoSeeder::class);
    $countAfterFirst = BehaviorRecord::query()->count();

    $this->seed(CounselingDemoSeeder::class);
    expect(BehaviorRecord::query()->count())->toBe($countAfterFirst);

    $severities = BehaviorRecord::query()
        ->with('pointRule')
        ->where('note', 'like', 'Demo adab:%')
        ->get()
        ->map(fn (BehaviorRecord $r): ?PointSeverity => $r->pointRule->severity)
        ->filter()
        ->unique()
        ->values()
        ->all();

    expect($severities)->toContain(PointSeverity::Ringan)
        ->toContain(PointSeverity::Sedang)
        ->toContain(PointSeverity::Berat);
});
