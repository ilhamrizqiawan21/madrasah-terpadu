<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\InvoiceStatus;
use App\Enums\PointCategory;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\BehaviorRecord;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('profil siswa memuat identitas, wali, rombel aktif, dan poin dari catatan aktif', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '2-A']);
    $student = Student::factory()->for($unit)->create(['name' => 'Dais']);
    Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
    Guardian::factory()->withGuardianAccount()->linkedTo($student)->create();
    BehaviorRecord::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'category' => PointCategory::GoodDeed, 'points' => 10]);
    BehaviorRecord::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'category' => PointCategory::Violation, 'points' => 5, 'status' => 'voided']);

    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($teacher)->get(route('admin.students.show', $student))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/students/show')
            ->where('student.name', 'Dais')
            ->where('student.classroom', '2-A')
            ->has('guardians', 1)
            ->where('behavior.merit', 10)
            ->where('behavior.violation', 0)
            ->has('behavior.records', 2)
            ->where('can.manage', false)
        );
});

test('profil siswa ditolak untuk peran tanpa izin lihat siswa', function (): void {
    $student = Student::factory()->create();
    $guard = User::factory()->create();
    $guard->assignRole(RoleEnum::GateOfficer->value);

    $this->get(route('admin.students.show', $student))->assertRedirect(route('login'));
    $this->actingAs($guard)->get(route('admin.students.show', $student))->assertForbidden();
});

test('profil siswa memuat keluarga, saudara berbagi wali, dan tagihan bila berizin', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $student = Student::factory()->for($unit)->create(['name' => 'Dais', 'father_name' => 'Ahmad', 'father_occupation' => 'Petani']);
    $sibling = Student::factory()->for($unit)->create(['name' => 'Aisyah']);
    Student::factory()->for($unit)->create(['name' => 'Orang lain']);
    $guardian = Guardian::factory()->withGuardianAccount()->linkedTo($student)->create();
    $guardian->students()->attach($sibling->id, ['relation' => $guardian->relation->value, 'is_primary' => true]);

    Invoice::factory()->create(['student_id' => $student->id, 'amount' => 150000, 'paid_total' => 50000, 'status' => InvoiceStatus::Partial]);
    Invoice::factory()->create(['student_id' => $student->id, 'amount' => 99000, 'status' => InvoiceStatus::Cancelled]);

    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    app(FeatureFlags::class)->update([Feature::Billing->value => false], $admin);
    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($admin)->get(route('admin.students.show', $student))
        ->assertInertia(fn (Assert $page) => $page
            ->where('family.father_name', 'Ahmad')
            ->has('siblings', 1)
            ->where('siblings.0.name', 'Aisyah')
            ->where('billing', null));

    app(FeatureFlags::class)->update([Feature::Billing->value => true], $admin);

    $this->actingAs($admin)->get(route('admin.students.show', $student))
        ->assertInertia(fn (Assert $page) => $page
            ->where('billing.total', 150000)
            ->where('billing.paid', 50000)
            ->where('billing.remaining', 100000)
            ->has('billing.items', 1));

    $this->actingAs($teacher)->get(route('admin.students.show', $student))
        ->assertInertia(fn (Assert $page) => $page->where('billing', null));
});

test('buku induk siswa bisa diekspor PDF dan Excel sesuai saringan', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    Student::factory()->for($unit)->count(2)->create();
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    $this->actingAs($admin)->get(route('admin.students.index', ['unit_id' => $unit->id, 'export' => 'pdf']))
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($admin)->get(route('admin.students.index', ['unit_id' => $unit->id, 'export' => 'excel']))
        ->assertOk()->assertDownload('buku-induk-siswa-mi.xlsx');
});

test('guru hanya melihat data siswa: tidak bisa menambah atau mengubah', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($teacher)->get(route('admin.students.index', ['unit_id' => $unit->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

    $this->actingAs($teacher)->post(route('admin.students.store'), [
        'unit_id' => $unit->id, 'nis' => 'X-1', 'name' => 'Coba', 'gender' => 'L', 'status' => 'active',
    ])->assertForbidden();
    expect(Student::query()->where('nis', 'X-1')->exists())->toBeFalse();
});
