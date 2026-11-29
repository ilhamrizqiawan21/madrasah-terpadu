<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Enums\Semester;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Graduation;
use App\Models\PromotionDecision;
use App\Models\PromotionRound;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function decisionUser(RoleEnum $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

/**
 * @return array{year: AcademicYear, homeroom: User, classroom: Classroom, students: list<Student>}
 */
function decisionSetup(string $grade = '2'): array
{
    $unit = Unit::factory()->create(['code' => 'MI']);
    foreach (['1', '2', '6'] as $i => $name) {
        GradeLevel::query()->create(['unit_id' => $unit->id, 'name' => $name, 'sort_order' => $i + 1]);
    }
    $year = AcademicYear::factory()->active()->create(['name' => '2026/2027', 'semester' => Semester::Genap, 'starts_on' => '2027-01-01', 'ends_on' => '2027-06-30']);
    $homeroom = decisionUser(RoleEnum::Teacher);
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['grade' => $grade, 'name' => "{$grade}-A", 'homeroom_teacher_id' => $homeroom->id]);
    $students = [];
    foreach ([1, 2] as $i) {
        $student = Student::factory()->for($unit)->create(['nis' => "900{$i}"]);
        Enrollment::query()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
        $students[] = $student;
    }

    return compact('year', 'homeroom', 'classroom', 'students');
}

test('wali kelas belum bisa memutuskan sebelum admin membuka periode', function (): void {
    ['homeroom' => $homeroom, 'classroom' => $classroom, 'students' => [$a, $b]] = decisionSetup();

    $this->actingAs($homeroom)
        ->post(route('admin.students.promotion-decisions.save', $classroom), [
            'entries' => [$a->id => ['decision' => 'promote'], $b->id => ['decision' => 'promote']],
            'submit' => true,
        ])
        ->assertSessionHasErrors('entries');
});

test('wali kelas mengajukan keputusan; tinggal kelas wajib catatan; guru lain ditolak; terkunci setelah diajukan', function (): void {
    ['year' => $year, 'homeroom' => $homeroom, 'classroom' => $classroom, 'students' => [$a, $b]] = decisionSetup();
    $admin = decisionUser(RoleEnum::Admin);
    $this->actingAs($admin)->post(route('admin.students.promotion-decisions.open'), ['academic_year_id' => $year->id])->assertRedirect();
    expect(PromotionRound::query()->where('academic_year_id', $year->id)->exists())->toBeTrue();

    $this->actingAs($homeroom)->get(route('admin.students.promotion-decisions.index'))
        ->assertInertia(fn (Assert $page) => $page->component('admin/students/promotion-decisions')->where('roundOpen', true)->has('roster', 2));

    $payload = ['entries' => [$a->id => ['decision' => 'promote'], $b->id => ['decision' => 'retain', 'note' => '']], 'submit' => true];
    $this->actingAs($homeroom)->post(route('admin.students.promotion-decisions.save', $classroom), $payload)
        ->assertSessionHasErrors("entries.{$b->id}.note");

    $other = decisionUser(RoleEnum::Teacher);
    $payload['entries'][$b->id]['note'] = 'Belum tuntas membaca.';
    $this->actingAs($other)->post(route('admin.students.promotion-decisions.save', $classroom), $payload)->assertForbidden();

    $this->actingAs($homeroom)->post(route('admin.students.promotion-decisions.save', $classroom), $payload)->assertSessionHasNoErrors();
    expect(PromotionDecision::query()->where('classroom_id', $classroom->id)->pluck('decision', 'student_id')->all())
        ->toBe([$a->id => 'promote', $b->id => 'retain']);

    // Terkunci: wali tidak bisa mengubah sampai admin membuka kembali.
    $this->actingAs($homeroom)->post(route('admin.students.promotion-decisions.save', $classroom), $payload)->assertSessionHasErrors('entries');
    $this->actingAs($admin)->post(route('admin.students.promotion-decisions.reopen', $classroom), ['reason' => 'Salah pilih'])->assertRedirect();
    $this->actingAs($homeroom)->post(route('admin.students.promotion-decisions.save', $classroom), $payload)->assertSessionHasNoErrors();
});

test('tingkat akhir: keputusan wali menjadi status kelulusan dan admin tidak bisa mengubah langsung', function (): void {
    ['year' => $year, 'homeroom' => $homeroom, 'classroom' => $classroom, 'students' => [$a, $b]] = decisionSetup('6');
    $admin = decisionUser(RoleEnum::Admin);
    PromotionRound::query()->create(['academic_year_id' => $year->id, 'opened_by' => $admin->id, 'opened_at' => now()]);

    $this->actingAs($homeroom)->post(route('admin.students.promotion-decisions.save', $classroom), [
        'entries' => [$a->id => ['decision' => 'graduate'], $b->id => ['decision' => 'not_graduate', 'note' => 'Nilai belum tuntas']],
        'submit' => true,
    ])->assertSessionHasNoErrors();

    expect(Graduation::query()->where('student_id', $a->id)->value('status'))->toBe(Graduation::PASSED)
        ->and(Graduation::query()->where('student_id', $b->id)->value('status'))->toBe(Graduation::FAILED);

    $this->actingAs($admin)->put(route('admin.graduations.decide', $b), ['status' => Graduation::PASSED])->assertStatus(422);
});

test('kepala unit meninjau rekap tetapi tidak bisa membuka periode', function (): void {
    ['year' => $year] = decisionSetup();
    $head = decisionUser(RoleEnum::UnitHead);

    $this->actingAs($head)->get(route('admin.students.promotions.index', ['source_year_id' => $year->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false)->has('decisionRound.summary', 1));
    $this->actingAs($head)->post(route('admin.students.promotion-decisions.open'), ['academic_year_id' => $year->id])->assertForbidden();
});
