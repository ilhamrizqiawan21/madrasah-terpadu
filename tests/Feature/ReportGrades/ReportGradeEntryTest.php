<?php

declare(strict_types=1);

use App\Enums\ReportTerm;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\GradeSubmission;
use App\Models\ReportLock;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * @return array{assignment: TeachingAssignment, teacher: User, homeroom: User, admin: User, students: list<Student>}
 */
function gradeSetup(): array
{
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $homeroom = User::factory()->create();
    $homeroom->assignRole(RoleEnum::Teacher->value);
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '4-A', 'grade' => '4', 'homeroom_teacher_id' => $homeroom->id]);
    $subject = Subject::factory()->create(['unit_id' => $unit->id, 'name' => 'Fikih']);
    $assignment = TeachingAssignment::factory()->create([
        'user_id' => $teacher->id, 'subject_id' => $subject->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id,
    ]);

    $students = [];
    foreach (['Budi', 'Aisyah'] as $name) {
        $student = Student::factory()->for($unit)->create(['name' => $name, 'status' => StudentStatus::Active]);
        Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
        $students[] = $student;
    }

    return compact('assignment', 'teacher', 'homeroom', 'admin', 'students');
}

function addScope(TeachingAssignment $assignment, User $actor, string $summary, bool $mid = true): AssessmentScope
{
    test()->actingAs($actor)
        ->post(route('admin.report-grades.scopes.store', $assignment), ['summary' => $summary, 'kktp' => 70, 'include_in_mid' => $mid])
        ->assertSessionHasNoErrors();

    return AssessmentScope::query()->where('teaching_assignment_id', $assignment->id)->orderByDesc('sequence')->firstOrFail();
}

test('guru pengampu mengisi nilai dan melihat nilai rapor, predikat, dan deskripsi gaya RDM', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'students' => [$budi, $aisyah]] = gradeSetup();
    $lm1 = addScope($assignment, $teacher, 'menganalisis tata cara bersuci dari hadas dan najis');
    $lm2 = addScope($assignment, $teacher, 'mempraktikkan wudu');

    $this->actingAs($teacher)->put(route('admin.report-grades.scores.update', $assignment), [
        'term' => 'mid',
        'entries' => [
            ['student_id' => $budi->id, 'scores' => [$lm1->id => 85, $lm2->id => 82], 'test' => 80],
            ['student_id' => $aisyah->id, 'scores' => [$lm1->id => 90, $lm2->id => null], 'test' => null],
        ],
    ])->assertSessionHasNoErrors();

    // Sel kosong yang belum pernah diisi tidak membuat baris (kosong ≠ 0).
    expect(SummativeScore::query()->count())->toBe(3)
        ->and(AuditLog::query()->where('action', 'grades.saved')->exists())->toBeTrue();

    $this->actingAs($teacher)
        ->get(route('admin.report-grades.show', ['assignment' => $assignment, 'term' => 'mid']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/report-grades/show')
            ->has('sheet.scopes', 2)
            ->where('sheet.students.0.name', 'Aisyah')
            ->where('sheet.students.0.report_score', null)
            ->where('sheet.students.0.status', 'Nilai STS belum diisi')
            ->where('sheet.students.1.report_score', 82)
            ->where('sheet.students.1.achievement_label', 'Baik')
            ->where('sheet.students.1.description', 'Menunjukkan penguasaan yang baik dalam menganalisis tata cara bersuci dari hadas dan najis.'));
});

test('guru lain ditolak, wali kelas hanya melihat, dan admin boleh mengubah', function (): void {
    ['assignment' => $assignment, 'homeroom' => $homeroom, 'admin' => $admin] = gradeSetup();
    $stranger = User::factory()->create();
    $stranger->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($stranger)->get(route('admin.report-grades.show', $assignment))->assertForbidden();
    $this->actingAs($stranger)->post(route('admin.report-grades.scopes.store', $assignment), ['summary' => 'x', 'kktp' => 70, 'include_in_mid' => true])->assertForbidden();

    $this->actingAs($homeroom)->get(route('admin.report-grades.show', $assignment))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.edit', false));
    $this->actingAs($homeroom)->post(route('admin.report-grades.scopes.store', $assignment), ['summary' => 'x', 'kktp' => 70, 'include_in_mid' => true])->assertForbidden();

    $this->actingAs($admin)->post(route('admin.report-grades.scopes.store', $assignment), ['summary' => 'Materi admin', 'kktp' => 70, 'include_in_mid' => true])
        ->assertSessionHasNoErrors();

    $this->get(route('admin.report-grades.index'))->assertOk();
    auth()->logout();
    $this->get(route('admin.report-grades.index'))->assertRedirect(route('login'));
});

test('daftar penugasan guru hanya memuat mapel yang ia ajar atau rombel perwaliannya', function (): void {
    ['teacher' => $teacher] = gradeSetup();
    TeachingAssignment::factory()->create();

    $this->actingAs($teacher)->get(route('admin.report-grades.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/report-grades/index')
            ->has('assignments.data', 1)
            ->where('assignments.data.0.subject', 'Fikih'));
});

test('nilai di luar 0 sampai 100 dan siswa di luar rombel ditolak', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'students' => [$budi]] = gradeSetup();
    $lm1 = addScope($assignment, $teacher, 'Bersuci');
    $outsider = Student::factory()->create();

    $this->actingAs($teacher)->put(route('admin.report-grades.scores.update', $assignment), [
        'term' => 'mid',
        'entries' => [['student_id' => $budi->id, 'scores' => [$lm1->id => 101], 'test' => 80]],
    ])->assertSessionHasErrors('entries.0.scores.'.$lm1->id);

    $this->actingAs($teacher)->put(route('admin.report-grades.scores.update', $assignment), [
        'term' => 'mid',
        'entries' => [['student_id' => $outsider->id, 'scores' => [$lm1->id => 80], 'test' => 80]],
    ])->assertSessionHasErrors('entries');

    expect(SummativeScore::query()->count())->toBe(0);
});

test('kirim ditolak bila ada siswa tanpa nilai rapor, lalu nilai terkunci setelah dikirim sampai admin membukanya', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'admin' => $admin, 'students' => [$budi, $aisyah]] = gradeSetup();
    $lm1 = addScope($assignment, $teacher, 'Bersuci');
    $save = fn (User $actor, int $value) => $this->actingAs($actor)->put(route('admin.report-grades.scores.update', $assignment), [
        'term' => 'mid',
        'entries' => [
            ['student_id' => $budi->id, 'scores' => [$lm1->id => $value], 'test' => 80],
            ['student_id' => $aisyah->id, 'scores' => [$lm1->id => 75], 'test' => 70],
        ],
    ]);

    $this->actingAs($teacher)->put(route('admin.report-grades.scores.update', $assignment), [
        'term' => 'mid',
        'entries' => [['student_id' => $budi->id, 'scores' => [$lm1->id => 80], 'test' => 80]],
    ]);
    $this->actingAs($teacher)->post(route('admin.report-grades.submit', $assignment), ['term' => 'mid'])
        ->assertSessionHasErrors('submit');

    $save($teacher, 80)->assertSessionHasNoErrors();
    $this->actingAs($teacher)->post(route('admin.report-grades.submit', $assignment), ['term' => 'mid'])
        ->assertSessionHasNoErrors();
    expect(GradeSubmission::query()->count())->toBe(1);

    $save($teacher, 95)->assertSessionHasErrors('entries');
    $save($teacher, 80)->assertSessionHasNoErrors();
    $this->actingAs($teacher)->post(route('admin.report-grades.scopes.store', $assignment), ['summary' => 'x', 'kktp' => 70, 'include_in_mid' => true])
        ->assertSessionHasErrors('scope');
    $this->actingAs($teacher)->delete(route('admin.report-grades.reopen', $assignment), ['term' => 'mid'])->assertForbidden();

    $this->actingAs($admin)->delete(route('admin.report-grades.reopen', $assignment), ['term' => 'mid'])
        ->assertSessionHasNoErrors();
    $save($teacher, 95)->assertSessionHasNoErrors();
    expect(AuditLog::query()->where('action', 'grades.reopened')->exists())->toBeTrue();
});

test('lingkup materi khusus rapor akhir tetap bisa diisi setelah STS dikirim, dan kiriman tidak bisa dibuka saat rombel dikunci', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'admin' => $admin, 'students' => [$budi, $aisyah]] = gradeSetup();
    $lm1 = addScope($assignment, $teacher, 'Bersuci');

    $this->actingAs($teacher)->put(route('admin.report-grades.scores.update', $assignment), [
        'term' => 'mid',
        'entries' => [
            ['student_id' => $budi->id, 'scores' => [$lm1->id => 80], 'test' => 80],
            ['student_id' => $aisyah->id, 'scores' => [$lm1->id => 70], 'test' => 70],
        ],
    ]);
    $this->actingAs($teacher)->post(route('admin.report-grades.submit', $assignment), ['term' => 'mid'])->assertSessionHasNoErrors();

    $lm2 = addScope($assignment, $teacher, 'Salat', mid: false);
    $this->actingAs($teacher)->put(route('admin.report-grades.scores.update', $assignment), [
        'term' => 'final',
        'entries' => [['student_id' => $budi->id, 'scores' => [$lm1->id => 80, $lm2->id => 88], 'test' => 90]],
    ])->assertSessionHasNoErrors();

    expect(TestScore::query()->where('term', ReportTerm::Final->value)->value('score'))->toBe('90.00');

    ReportLock::query()->create(['classroom_id' => $assignment->classroom_id, 'term' => 'mid', 'locked_by' => $admin->id, 'locked_at' => now()]);
    $this->actingAs($admin)->delete(route('admin.report-grades.reopen', $assignment), ['term' => 'mid'])
        ->assertSessionHasErrors('submit');
});

test('menghapus lingkup materi merapatkan urutan agar tetap cocok dengan sheet SUM di RDM', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher] = gradeSetup();
    $lm1 = addScope($assignment, $teacher, 'Satu');
    addScope($assignment, $teacher, 'Dua');
    addScope($assignment, $teacher, 'Tiga');

    $this->actingAs($teacher)->delete(route('admin.report-grades.scopes.destroy', ['assignment' => $assignment, 'scope' => $lm1]))
        ->assertSessionHasNoErrors();

    expect(AssessmentScope::query()->orderBy('sequence')->pluck('summary', 'sequence')->all())->toBe([1 => 'Dua', 2 => 'Tiga']);
});

test('guru menimpa deskripsi capaian dan mengosongkannya untuk kembali ke kalimat otomatis', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'students' => [$budi]] = gradeSetup();
    $lm1 = addScope($assignment, $teacher, 'Bersuci');
    $this->actingAs($teacher)->put(route('admin.report-grades.scores.update', $assignment), [
        'term' => 'mid',
        'entries' => [['student_id' => $budi->id, 'scores' => [$lm1->id => 90], 'test' => 90]],
    ]);

    $this->actingAs($teacher)->put(route('admin.report-grades.descriptions.update', ['assignment' => $assignment, 'student' => $budi]), [
        'term' => 'mid', 'description' => 'Ananda sangat tekun berwudu.',
    ])->assertSessionHasNoErrors();

    $this->get(route('admin.report-grades.show', $assignment))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sheet.students.1.description', 'Ananda sangat tekun berwudu.')
            ->where('sheet.students.1.description_edited', true));

    $this->put(route('admin.report-grades.descriptions.update', ['assignment' => $assignment, 'student' => $budi]), ['term' => 'mid', 'description' => ''])
        ->assertSessionHasNoErrors();
    $this->get(route('admin.report-grades.show', $assignment))
        ->assertInertia(fn (Assert $page) => $page->where('sheet.students.1.description_edited', false));

    $this->put(route('admin.report-grades.descriptions.update', ['assignment' => $assignment, 'student' => Student::factory()->create()]), ['term' => 'mid', 'description' => 'x'])
        ->assertNotFound();
});

test('KKTP dan bobot tersimpan dan bobot nol semua ditolak', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher] = gradeSetup();
    $payload = ['kktp' => 75, 'mid_weight_summative' => 60, 'mid_weight_test' => 40, 'final_weight_summative' => 40, 'final_weight_mid_test' => 20, 'final_weight_final_test' => 40];

    $this->actingAs($teacher)->put(route('admin.report-grades.config.update', $assignment), $payload)->assertSessionHasNoErrors();
    $this->get(route('admin.report-grades.show', $assignment))
        ->assertInertia(fn (Assert $page) => $page->where('sheet.config.kktp', 75)->where('intervals.1.min', 75)->where('intervals.1.max', 83));

    $this->put(route('admin.report-grades.config.update', $assignment), [...$payload, 'mid_weight_summative' => 0, 'mid_weight_test' => 0])
        ->assertSessionHasErrors('config');
});
