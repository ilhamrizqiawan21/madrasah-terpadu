<?php

declare(strict_types=1);

use App\Enums\BehaviorRecordStatus;
use App\Enums\Feature;
use App\Enums\PointCategory;
use App\Enums\PointSeverity;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\BehaviorRecord;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FeatureFlag;
use App\Models\PointRule;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    FeatureFlag::query()->updateOrCreate(
        ['key' => Feature::Behavior->value],
        ['enabled' => true]
    );
});

test('otorisasi rekap bulanan adab: admin, kepala unit, BK, wali kelas diizinkan; guru biasa, bendahara, wali 403', function (): void {
    $unitA = Unit::factory()->create(['code' => 'MI']);
    $unitB = Unit::factory()->create(['code' => 'RA']);
    $year = AcademicYear::factory()->active()->create();

    $homeroomTeacher = User::factory()->create();
    $homeroomTeacher->assignRole(Role::Teacher->value);
    $otherTeacher = User::factory()->create();
    $otherTeacher->assignRole(Role::Teacher->value);

    $classA = Classroom::factory()->for($unitA)->for($year)->create(['name' => '1-A', 'homeroom_teacher_id' => $homeroomTeacher->id]);
    $classB = Classroom::factory()->for($unitB)->for($year)->create(['name' => '1-B']);

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    $unitHead = User::factory()->create();
    $unitHead->assignRole(Role::UnitHead->value);
    StaffProfile::query()->create(['user_id' => $unitHead->id, 'unit_id' => $unitA->id]);

    $counselor = User::factory()->create();
    $counselor->assignRole(Role::Counselor->value);

    $accountant = User::factory()->create();
    $accountant->assignRole(Role::Treasurer->value);

    $guardian = User::factory()->create();
    $guardian->assignRole(Role::Guardian->value);

    $this->actingAs($admin)->get(route('admin.behavior.monthly-recap.index'))->assertOk();
    $this->actingAs($unitHead)->get(route('admin.behavior.monthly-recap.index'))->assertOk();
    $this->actingAs($counselor)->get(route('admin.behavior.monthly-recap.index'))->assertOk();
    $this->actingAs($homeroomTeacher)->get(route('admin.behavior.monthly-recap.index', ['classroom_id' => $classA->id]))->assertOk();

    // IDOR: wali kelas mencoba membuka rombel lain, kepala unit mencoba membuka unit lain -> 403
    $this->actingAs($homeroomTeacher)->get(route('admin.behavior.monthly-recap.index', ['classroom_id' => $classB->id]))->assertForbidden();
    $this->actingAs($unitHead)->get(route('admin.behavior.monthly-recap.index', ['unit_id' => $unitB->id]))->assertForbidden();

    // Peran lain -> 403
    $this->actingAs($otherTeacher)->get(route('admin.behavior.monthly-recap.index'))->assertForbidden();
    $this->actingAs($accountant)->get(route('admin.behavior.monthly-recap.index'))->assertForbidden();
    $this->actingAs($guardian)->get(route('admin.behavior.monthly-recap.index'))->assertForbidden();
});

test('rekap bulanan menghitung angka per tingkat, perbandingan bulan lalu, mengecualikan catatan batal & siswa terhapus, dan ekspor PDF/XLSX', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '2-A']);

    $student = Student::factory()->for($unit)->create(['name' => 'Ahmad Rekap']);
    $deletedStudent = Student::factory()->for($unit)->create(['name' => 'Siswa Terhapus']);
    Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
    Enrollment::factory()->create(['student_id' => $deletedStudent->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    $rRingan = PointRule::factory()->create(['unit_id' => $unit->id, 'code' => 'P-R', 'category' => PointCategory::Violation, 'severity' => PointSeverity::Ringan, 'points' => 2]);
    $rSedang = PointRule::factory()->create(['unit_id' => $unit->id, 'code' => 'P-S', 'category' => PointCategory::Violation, 'severity' => PointSeverity::Sedang, 'points' => 5]);
    $rBerat = PointRule::factory()->create(['unit_id' => $unit->id, 'code' => 'P-B', 'category' => PointCategory::Violation, 'severity' => PointSeverity::Berat, 'points' => 15]);
    $rBaik = PointRule::factory()->create(['unit_id' => $unit->id, 'code' => 'KB-1', 'category' => PointCategory::GoodDeed, 'severity' => null, 'points' => 4]);

    // Bulan sebelumnya (2026-10): 5 poin pelanggaran
    BehaviorRecord::query()->create([
        'student_id' => $student->id, 'academic_year_id' => $year->id, 'point_rule_id' => $rSedang->id,
        'category' => PointCategory::Violation->value, 'points' => 5, 'occurred_on' => '2026-10-15',
        'recorded_by' => $admin->id, 'status' => BehaviorRecordStatus::Active->value,
    ]);

    // Bulan target (2026-11, termasuk hari terakhir 2026-11-30): ringan 2 + sedang 5 + berat 15 = 22, kebaikan 4
    BehaviorRecord::query()->create([
        'student_id' => $student->id, 'academic_year_id' => $year->id, 'point_rule_id' => $rRingan->id,
        'category' => PointCategory::Violation->value, 'points' => 2, 'occurred_on' => '2026-11-05',
        'recorded_by' => $admin->id, 'status' => BehaviorRecordStatus::Active->value,
    ]);
    BehaviorRecord::query()->create([
        'student_id' => $student->id, 'academic_year_id' => $year->id, 'point_rule_id' => $rSedang->id,
        'category' => PointCategory::Violation->value, 'points' => 5, 'occurred_on' => '2026-11-10',
        'recorded_by' => $admin->id, 'status' => BehaviorRecordStatus::Active->value,
    ]);
    BehaviorRecord::query()->create([
        'student_id' => $student->id, 'academic_year_id' => $year->id, 'point_rule_id' => $rBerat->id,
        'category' => PointCategory::Violation->value, 'points' => 15, 'occurred_on' => '2026-11-30',
        'recorded_by' => $admin->id, 'status' => BehaviorRecordStatus::Active->value,
    ]);
    BehaviorRecord::query()->create([
        'student_id' => $student->id, 'academic_year_id' => $year->id, 'point_rule_id' => $rBaik->id,
        'category' => PointCategory::GoodDeed->value, 'points' => 4, 'occurred_on' => '2026-11-12',
        'recorded_by' => $admin->id, 'status' => BehaviorRecordStatus::Active->value,
    ]);

    // Catatan berstatus batal -> TIDAK dihitung
    BehaviorRecord::query()->create([
        'student_id' => $student->id, 'academic_year_id' => $year->id, 'point_rule_id' => $rBerat->id,
        'category' => PointCategory::Violation->value, 'points' => 15, 'occurred_on' => '2026-11-20',
        'recorded_by' => $admin->id, 'status' => BehaviorRecordStatus::Voided->value,
    ]);

    // Bulan berikutnya (2026-12-01) -> TIDAK masuk 2026-11
    BehaviorRecord::query()->create([
        'student_id' => $student->id, 'academic_year_id' => $year->id, 'point_rule_id' => $rBerat->id,
        'category' => PointCategory::Violation->value, 'points' => 15, 'occurred_on' => '2026-12-01',
        'recorded_by' => $admin->id, 'status' => BehaviorRecordStatus::Active->value,
    ]);

    // Siswa terhapus -> TIDAK dihitung
    BehaviorRecord::query()->create([
        'student_id' => $deletedStudent->id, 'academic_year_id' => $year->id, 'point_rule_id' => $rBerat->id,
        'category' => PointCategory::Violation->value, 'points' => 15, 'occurred_on' => '2026-11-18',
        'recorded_by' => $admin->id, 'status' => BehaviorRecordStatus::Active->value,
    ]);
    $deletedStudent->delete();

    $this->actingAs($admin)
        ->get(route('admin.behavior.monthly-recap.index', ['month' => '2026-11', 'classroom_id' => $classroom->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/reports/behavior-recap')
            ->where('summary.students', 1)
            ->where('summary.violation_points', 22)
            ->where('summary.ringan_count', 1)
            ->where('summary.sedang_count', 1)
            ->where('summary.berat_count', 1)
            ->where('summary.merit_points', 4)
            ->has('attention', 1)
            ->where('rows.data.0.student_id', $student->id)
            ->where('rows.data.0.violation_diff', 17)
        );

    $this->actingAs($admin)
        ->get(route('admin.behavior.monthly-recap.pdf', ['month' => '2026-11', 'classroom_id' => $classroom->id]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($admin)
        ->get(route('admin.behavior.monthly-recap.excel', ['month' => '2026-11', 'classroom_id' => $classroom->id]))
        ->assertOk();
});
