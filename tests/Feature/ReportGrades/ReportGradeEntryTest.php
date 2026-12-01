<?php

declare(strict_types=1);

use App\Domain\Grading\CompetencyDescriber;
use App\Enums\Achievement;
use App\Enums\ReportTerm;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\GradeSubmission;
use App\Models\GradingConfig;
use App\Models\ReportKktpDefault;
use App\Models\ReportLock;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Testing\TestResponse;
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

/**
 * Tambah LM beserta nilainya lewat modal "Tambah Nilai" (rapor-sts layar 11).
 *
 * @param  array<int, int|float|null>  $scores
 */
function addScope(TeachingAssignment $assignment, User $actor, string $summary, bool $mid = true, array $scores = []): AssessmentScope
{
    test()->actingAs($actor)
        ->post(route('admin.report-grades.scopes.store', $assignment), ['summary' => $summary, 'kktp' => 70, 'include_in_mid' => $mid, 'scores' => $scores])
        ->assertSessionHasNoErrors();

    return AssessmentScope::query()->where('teaching_assignment_id', $assignment->id)->orderByDesc('sequence')->firstOrFail();
}

/**
 * @param  array<int, int|float|null>  $scores
 */
function updateScope(TeachingAssignment $assignment, User $actor, AssessmentScope $scope, array $scores): TestResponse
{
    return test()->actingAs($actor)->put(route('admin.report-grades.scopes.update', ['assignment' => $assignment, 'scope' => $scope]), [
        'summary' => $scope->summary, 'kktp' => $scope->kktp, 'include_in_mid' => $scope->include_in_mid, 'scores' => $scores,
    ]);
}

/**
 * @param  array<int, int|float|null>  $scores
 */
function saveTests(TeachingAssignment $assignment, User $actor, string $term, array $scores): TestResponse
{
    return test()->actingAs($actor)->put(route('admin.report-grades.tests.update', $assignment), ['term' => $term, 'scores' => $scores]);
}

test('guru menambah LM beserta nilainya, mengisi tes STS, lalu melihat nilai rapor, predikat, dan capaian gaya RDM', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'students' => [$budi, $aisyah]] = gradeSetup();
    addScope($assignment, $teacher, 'menganalisis tata cara bersuci dari hadas dan najis', scores: [$budi->id => 85, $aisyah->id => 90]);
    addScope($assignment, $teacher, 'mempraktikkan wudu', scores: [$budi->id => 82, $aisyah->id => null]);
    saveTests($assignment, $teacher, 'mid', [$budi->id => 80, $aisyah->id => null])->assertSessionHasNoErrors();

    // Sel kosong yang belum pernah diisi tidak membuat baris (kosong ≠ 0).
    expect(SummativeScore::query()->whereNotNull('score')->count())->toBe(3)
        ->and(TestScore::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'grades.saved')->exists())->toBeTrue();

    $this->actingAs($teacher)
        ->get(route('admin.report-grades.show', ['assignment' => $assignment, 'term' => 'mid']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/report-grades/assessment')
            ->where('students.0.name', 'Aisyah')
            ->where('students.0.report_score', null)
            ->where('students.0.status', 'Nilai STS belum diisi')
            ->where('students.1.report_score', 82)
            ->where('students.1.achievement_label', 'Baik')
            ->where('students.1.description', 'Menunjukkan penguasaan yang baik dalam menganalisis tata cara bersuci dari hadas dan najis.')
            ->where('complete', false));

    $this->get(route('admin.report-grades.summative', $assignment))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/report-grades/summative')
            ->has('scopes', 2)
            ->where('students.1.average', '83.5000'));

    $this->get(route('admin.report-grades.tests', ['assignment' => $assignment, 'term' => 'mid']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/report-grades/tests')
            ->where('students.1.score', '80.00')
            ->where('testWeight', 50));

    $this->get(route('admin.report-grades.weights', $assignment))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/report-grades/weights')->where('config.kktp', 70));
});

test('mengubah LM memperbarui nilainya tanpa menyentuh nilai tes', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'students' => [$budi]] = gradeSetup();
    $lm1 = addScope($assignment, $teacher, 'Bersuci', scores: [$budi->id => 70]);
    saveTests($assignment, $teacher, 'mid', [$budi->id => 88])->assertSessionHasNoErrors();

    updateScope($assignment, $teacher, $lm1, [$budi->id => 92])->assertSessionHasNoErrors();

    expect(SummativeScore::query()->where('assessment_scope_id', $lm1->id)->value('score'))->toBe('92.00')
        ->and(TestScore::query()->value('score'))->toBe('88.00');
});

test('guru lain ditolak, wali kelas & kepala hanya melihat, dan admin boleh mengubah', function (): void {
    ['assignment' => $assignment, 'homeroom' => $homeroom, 'admin' => $admin] = gradeSetup();
    $stranger = User::factory()->create();
    $stranger->assignRole(RoleEnum::Teacher->value);
    $head = User::factory()->create();
    $head->assignRole(RoleEnum::UnitHead->value);
    $payload = ['summary' => 'x', 'kktp' => 70, 'include_in_mid' => true, 'scores' => []];

    $this->actingAs($stranger)->get(route('admin.report-grades.show', $assignment))->assertForbidden();
    $this->actingAs($stranger)->post(route('admin.report-grades.scopes.store', $assignment), $payload)->assertForbidden();

    foreach ([$homeroom, $head] as $viewer) {
        $this->actingAs($viewer)->get(route('admin.report-grades.show', $assignment))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.edit', false));
        $this->actingAs($viewer)->post(route('admin.report-grades.scopes.store', $assignment), $payload)->assertForbidden();
    }

    $this->actingAs($admin)->post(route('admin.report-grades.scopes.store', $assignment), [...$payload, 'summary' => 'Materi admin'])
        ->assertSessionHasNoErrors();

    $this->get(route('admin.report-grades.index'))->assertOk();
    auth()->logout();
    $this->get(route('admin.report-grades.index'))->assertRedirect(route('login'));
});

test('daftar penilaian guru hanya memuat mapel yang ia ajar, dikelompokkan per mapel dengan status kirim', function (): void {
    ['teacher' => $teacher, 'assignment' => $assignment] = gradeSetup();
    TeachingAssignment::factory()->create();
    GradeSubmission::query()->create(['teaching_assignment_id' => $assignment->id, 'term' => 'mid', 'submitted_by' => $teacher->id, 'submitted_at' => now()]);

    $this->actingAs($teacher)->get(route('admin.report-grades.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/report-grades/index')
            ->has('groups', 1)
            ->where('groups.0.subject', 'Fikih')
            ->where('groups.0.items.0.classroom', '4-A')
            ->where('groups.0.items.0.submitted', true));

    $this->get(route('admin.report-grades.index', ['term' => 'final']))
        ->assertInertia(fn (Assert $page) => $page->where('groups.0.items.0.submitted', false));
});

test('nilai di luar 0 sampai 100 dan siswa di luar rombel ditolak', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'students' => [$budi]] = gradeSetup();
    $lm1 = addScope($assignment, $teacher, 'Bersuci');
    $outsider = Student::factory()->create();

    updateScope($assignment, $teacher, $lm1, [$budi->id => 101])->assertSessionHasErrors('scores.'.$budi->id);
    saveTests($assignment, $teacher, 'mid', [$budi->id => -1])->assertSessionHasErrors('scores.'.$budi->id);
    updateScope($assignment, $teacher, $lm1, [$outsider->id => 80])->assertSessionHasErrors('entries');
    saveTests($assignment, $teacher, 'mid', [$outsider->id => 80])->assertSessionHasErrors('entries');

    expect(SummativeScore::query()->count())->toBe(0)
        ->and(TestScore::query()->count())->toBe(0);
});

test('kirim ditolak bila ada siswa tanpa nilai rapor; setelah kirim nilai terkunci sampai wali kelas membatalkan kiriman', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'homeroom' => $homeroom, 'students' => [$budi, $aisyah]] = gradeSetup();
    $lm1 = addScope($assignment, $teacher, 'Bersuci', scores: [$budi->id => 80]);
    saveTests($assignment, $teacher, 'mid', [$budi->id => 80]);

    $this->actingAs($teacher)->post(route('admin.report-grades.submit', $assignment), ['term' => 'mid'])
        ->assertSessionHasErrors('submit');

    updateScope($assignment, $teacher, $lm1, [$budi->id => 80, $aisyah->id => 75])->assertSessionHasNoErrors();
    saveTests($assignment, $teacher, 'mid', [$budi->id => 80, $aisyah->id => 70])->assertSessionHasNoErrors();
    $this->actingAs($teacher)->post(route('admin.report-grades.submit', $assignment), ['term' => 'mid'])
        ->assertSessionHasNoErrors();
    expect(GradeSubmission::query()->count())->toBe(1);

    updateScope($assignment, $teacher, $lm1, [$budi->id => 95])->assertSessionHasErrors('scope');
    saveTests($assignment, $teacher, 'mid', [$budi->id => 95])->assertSessionHasErrors('entries');
    saveTests($assignment, $teacher, 'mid', [$budi->id => 80])->assertSessionHasNoErrors();
    $this->actingAs($teacher)->post(route('admin.report-grades.scopes.store', $assignment), ['summary' => 'x', 'kktp' => 70, 'include_in_mid' => true, 'scores' => []])
        ->assertSessionHasErrors('scope');
    $this->actingAs($teacher)->delete(route('admin.report-grades.reopen', $assignment), ['term' => 'mid'])->assertForbidden();

    // rapor-sts FR-NIL-11: wali kelas rombel itu boleh membatalkan kiriman.
    $this->actingAs($homeroom)->delete(route('admin.report-grades.reopen', $assignment), ['term' => 'mid'])
        ->assertSessionHasNoErrors();
    saveTests($assignment, $teacher, 'mid', [$budi->id => 95])->assertSessionHasNoErrors();
    expect(AuditLog::query()->where('action', 'grades.reopened')->exists())->toBeTrue();
});

test('lingkup materi khusus rapor akhir tetap bisa diisi setelah STS dikirim, dan kiriman tidak bisa dibatalkan saat kelas dikunci', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'admin' => $admin, 'students' => [$budi, $aisyah]] = gradeSetup();
    addScope($assignment, $teacher, 'Bersuci', scores: [$budi->id => 80, $aisyah->id => 70]);
    saveTests($assignment, $teacher, 'mid', [$budi->id => 80, $aisyah->id => 70]);
    $this->actingAs($teacher)->post(route('admin.report-grades.submit', $assignment), ['term' => 'mid'])->assertSessionHasNoErrors();

    addScope($assignment, $teacher, 'Salat', mid: false, scores: [$budi->id => 88]);
    saveTests($assignment, $teacher, 'final', [$budi->id => 90])->assertSessionHasNoErrors();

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

test('guru menimpa capaian kompetensi dan mengosongkannya untuk kembali ke kalimat otomatis', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'students' => [$budi]] = gradeSetup();
    addScope($assignment, $teacher, 'Bersuci', scores: [$budi->id => 90]);
    saveTests($assignment, $teacher, 'mid', [$budi->id => 90]);

    $this->actingAs($teacher)->put(route('admin.report-grades.descriptions.update', ['assignment' => $assignment, 'student' => $budi]), [
        'term' => 'mid', 'description' => 'Ananda sangat tekun berwudu.',
    ])->assertSessionHasNoErrors();

    $this->get(route('admin.report-grades.show', $assignment))
        ->assertInertia(fn (Assert $page) => $page
            ->where('students.1.description', 'Ananda sangat tekun berwudu.')
            ->where('students.1.description_edited', true));

    $this->put(route('admin.report-grades.descriptions.update', ['assignment' => $assignment, 'student' => $budi]), ['term' => 'mid', 'description' => ''])
        ->assertSessionHasNoErrors();
    $this->get(route('admin.report-grades.show', $assignment))
        ->assertInertia(fn (Assert $page) => $page->where('students.1.description_edited', false));

    $this->put(route('admin.report-grades.descriptions.update', ['assignment' => $assignment, 'student' => Student::factory()->create()]), ['term' => 'mid', 'description' => 'x'])
        ->assertNotFound();
});

test('KKTP dan bobot tersimpan, bobot nol semua ditolak, dan KKTP bawaan operator dipakai sebelum guru mengatur', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher] = gradeSetup();
    ReportKktpDefault::query()->create(['subject_id' => $assignment->subject_id, 'grade' => '4', 'kktp' => 72]);

    $this->actingAs($teacher)->get(route('admin.report-grades.weights', $assignment))
        ->assertInertia(fn (Assert $page) => $page->where('config.kktp', 72)->where('defaultKktp', 72));

    $payload = ['kktp' => 75, 'mid_weight_summative' => 60, 'mid_weight_test' => 40, 'final_weight_summative' => 40, 'final_weight_mid_test' => 20, 'final_weight_final_test' => 40];
    $this->put(route('admin.report-grades.config.update', $assignment), $payload)->assertSessionHasNoErrors();
    $this->get(route('admin.report-grades.weights', $assignment))
        ->assertInertia(fn (Assert $page) => $page->where('config.kktp', 75)->where('intervals.1.min', 75)->where('intervals.1.max', 83));
    expect(GradingConfig::query()->value('mid_weight_test'))->toBe(40);

    $this->put(route('admin.report-grades.config.update', $assignment), [...$payload, 'mid_weight_summative' => 0, 'mid_weight_test' => 0])
        ->assertSessionHasErrors('config');
});

test('setelah STS dikirim, KKTP & bobot STS terkunci tetapi bobot rapor akhir tetap bisa diatur', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'students' => [$budi, $aisyah]] = gradeSetup();
    addScope($assignment, $teacher, 'Bersuci', scores: [$budi->id => 80, $aisyah->id => 75]);
    saveTests($assignment, $teacher, 'mid', [$budi->id => 80, $aisyah->id => 70]);
    $this->actingAs($teacher)->post(route('admin.report-grades.submit', $assignment), ['term' => 'mid'])->assertSessionHasNoErrors();

    $base = ['kktp' => 70, 'mid_weight_summative' => 50, 'mid_weight_test' => 50, 'final_weight_summative' => 50, 'final_weight_mid_test' => 0, 'final_weight_final_test' => 50];
    $this->put(route('admin.report-grades.config.update', $assignment), [...$base, 'final_weight_mid_test' => 20, 'final_weight_final_test' => 30])
        ->assertSessionHasNoErrors();
    expect(GradingConfig::query()->value('final_weight_mid_test'))->toBe(20);

    $this->put(route('admin.report-grades.config.update', $assignment), [...$base, 'kktp' => 75])->assertSessionHasErrors('config');
    $this->get(route('admin.report-grades.weights', $assignment))
        ->assertInertia(fn (Assert $page) => $page->where('submittedTerms', ['mid']));
});

test('kalimat capaian mengecilkan huruf awal TP kecuali nama diri', function (): void {
    $describe = fn (string $summary): ?string => CompetencyDescriber::describe(Achievement::Good, [['sequence' => 1, 'summary' => $summary, 'kktp' => 70, 'score' => 85]]);

    expect($describe('Mengenal bangun datar.'))->toBe('Menunjukkan penguasaan yang baik dalam mengenal bangun datar.')
        ->and($describe('IPA terpadu'))->toBe('Menunjukkan penguasaan yang baik dalam IPA terpadu.')
        ->and($describe("Al-Qur'an surah pendek"))->toBe("Menunjukkan penguasaan yang baik dalam Al-Qur'an surah pendek.");
});
