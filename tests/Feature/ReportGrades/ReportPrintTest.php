<?php

declare(strict_types=1);

use App\Enums\ReportTerm;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\GradeSubmission;
use App\Models\ReportCard;
use App\Models\ReportHomeroomRecord;
use App\Models\ReportKktpDefault;
use App\Models\ReportLock;
use App\Models\ReportPrintSetting;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReportGrades\ReportCardBuilder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');
});

/**
 * @return array{classroom: Classroom, homeroom: User, admin: User, student: Student}
 */
function printSetup(): array
{
    $unit = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqamah']);
    $year = AcademicYear::factory()->active()->create(['name' => '2026/2027']);
    $homeroom = User::factory()->create(['name' => 'Bu Wali']);
    $homeroom->assignRole(RoleEnum::Teacher->value);
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '5-A', 'grade' => '5', 'homeroom_teacher_id' => $homeroom->id]);
    $student = Student::factory()->for($unit)->create(['name' => 'Rafi', 'status' => StudentStatus::Active]);
    Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);

    foreach ([['Al-Quran Hadis', 'Pendidikan Agama Islam', 1, 90], ['Bahasa Indonesia', null, 2, 70], ['Fikih', 'Pendidikan Agama Islam', 3, 80]] as [$name, $group, $position, $score]) {
        $subject = Subject::factory()->create(['unit_id' => $unit->id, 'name' => $name, 'report_group' => $group, 'report_position' => $position]);
        $assignment = TeachingAssignment::factory()->create(['subject_id' => $subject->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
        $scope = AssessmentScope::query()->create(['teaching_assignment_id' => $assignment->id, 'sequence' => 1, 'summary' => "materi {$name}", 'kktp' => 70]);
        SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $student->id, 'score' => $score]);
        TestScore::query()->create(['teaching_assignment_id' => $assignment->id, 'student_id' => $student->id, 'term' => 'mid', 'score' => $score]);
        GradeSubmission::query()->create(['teaching_assignment_id' => $assignment->id, 'term' => 'mid', 'submitted_by' => $admin->id, 'submitted_at' => now()]);
    }
    ReportHomeroomRecord::query()->create(['classroom_id' => $classroom->id, 'student_id' => $student->id, 'term' => 'mid', 'sick' => 2, 'permit' => 1, 'absent' => 0, 'note' => 'Pertahankan prestasimu.']);

    return compact('classroom', 'homeroom', 'admin', 'student');
}

test('data rapor menyusun mapel segrup sebagai sub-mapel A, B di bawah induknya beserta nilai, capaian, fase, dan kehadiran', function (): void {
    ['classroom' => $classroom] = printSetup();

    $data = app(ReportCardBuilder::class)->build($classroom, ReportTerm::Mid);
    $student = $data['students'][0];

    expect($data['classroom'])->toBe(['name' => '5-A', 'phase' => 'C'])
        ->and($data['settings']['title'])->toBe('LAPORAN HASIL SUMATIF TENGAH SEMESTER')
        ->and($data['termCode'])->toBe('STS')
        ->and(array_map(fn (array $r): array => [$r['number'], $r['letter'], $r['name'], $r['score']], $student['subjects']))->toBe([
            ['1', null, 'Pendidikan Agama Islam', null],
            ['', 'A.', 'Al-Quran Hadis', 90],
            ['', 'B.', 'Fikih', 80],
            ['2', null, 'Bahasa Indonesia', 70],
        ])
        ->and($student['subjects'][1]['description'])->toBe('Menunjukkan penguasaan yang sangat baik dalam materi Al-Quran Hadis.')
        ->and($student['attendance']['sick'])->toBe(2)
        ->and($student['attendance']['note'])->toBe('Pertahankan prestasimu.');
});

test('wali kelas mencetak PDF rapor rombelnya, siswa lain 404, dan guru lain ditolak', function (): void {
    ['classroom' => $classroom, 'homeroom' => $homeroom, 'student' => $student] = printSetup();
    $stranger = User::factory()->create();
    $stranger->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($homeroom)->get(route('admin.report-classes.pdf', ['classroom' => $classroom, 'term' => 'mid', 'student_id' => $student->id]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    $this->actingAs($homeroom)->get(route('admin.report-classes.pdf', ['classroom' => $classroom, 'term' => 'mid', 'student_id' => Student::factory()->create()->id]))
        ->assertNotFound();
    $this->actingAs($stranger)->get(route('admin.report-classes.pdf', ['classroom' => $classroom, 'term' => 'mid']))
        ->assertForbidden();
});

test('terbit rapor butuh kunci kelas lalu tersimpan sebagai e-rapor terbit untuk wali murid, termasuk rapor akhir semester', function (): void {
    ['classroom' => $classroom, 'homeroom' => $homeroom, 'student' => $student] = printSetup();

    $this->actingAs($homeroom)->post(route('admin.report-classes.publish', $classroom), ['term' => 'mid'])
        ->assertSessionHasErrors('publish');

    ReportLock::query()->create(['classroom_id' => $classroom->id, 'term' => 'mid', 'locked_by' => $homeroom->id, 'locked_at' => now()]);
    $this->actingAs($homeroom)->post(route('admin.report-classes.publish', $classroom), ['term' => 'mid'])
        ->assertSessionHasNoErrors();

    $card = ReportCard::query()->sole();
    expect($card->student_id)->toBe($student->id)
        ->and($card->semester)->toBe('sts-odd')
        ->and($card->published_at)->not->toBeNull();
    Storage::disk('local')->assertExists($card->file_path);

    $this->get(route('admin.report-classes.print', ['classroom_id' => $classroom->id, 'term' => 'mid']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/report-classes/print')
            ->where('students.0.id', $student->id)
            ->whereNot('students.0.published_at', null)
            ->where('can.publish', true));

    // Menu unggah PDF dihapus: rapor akhir semester juga diterbitkan dari aplikasi.
    $this->post(route('admin.report-classes.publish', $classroom), ['term' => 'final'])->assertSessionHasErrors('publish');
    ReportLock::query()->create(['classroom_id' => $classroom->id, 'term' => 'final', 'locked_by' => $homeroom->id, 'locked_at' => now()]);
    $this->post(route('admin.report-classes.publish', $classroom), ['term' => 'final'])->assertSessionHasNoErrors();
    expect(ReportCard::query()->where('semester', 'odd')->exists())->toBeTrue();
});

test('pengaturan cetak hanya bisa diubah operator, berlaku untuk unit, dan bagian rapor bisa disembunyikan', function (): void {
    ['classroom' => $classroom, 'homeroom' => $homeroom, 'admin' => $admin] = printSetup();
    $payload = [
        'unit_id' => $classroom->unit_id, 'academic_year_id' => $classroom->academic_year_id, 'term' => 'mid',
        'title' => 'Laporan hasil STS', 'score_label' => 'Nilai', 'place' => 'Kolaka', 'printed_on' => '2026-10-10', 'paper' => 'f4',
        'show_competency' => false, 'show_attendance' => true, 'show_homeroom_note' => true, 'show_parent_response' => false,
        'show_extracurricular' => false, 'show_achievement' => false, 'show_total_row' => true,
    ];

    $this->actingAs($homeroom)->put(route('admin.report-settings.print.update'), $payload)->assertForbidden();
    $this->actingAs($homeroom)->get(route('admin.report-settings.print'))->assertForbidden();
    $this->actingAs($admin)->put(route('admin.report-settings.print.update'), $payload)->assertSessionHasNoErrors();

    $setting = ReportPrintSetting::query()->sole();
    expect($setting->title)->toBe('LAPORAN HASIL STS')
        ->and($setting->paper)->toBe('f4')
        ->and($setting->show_competency)->toBeFalse()
        ->and($setting->show_total_row)->toBeTrue();

    $this->get(route('admin.report-settings.print', ['unit_id' => $classroom->unit_id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('settings.score_label', 'Nilai')->where('settings.saved', true));

    $this->actingAs($homeroom)->get(route('admin.report-classes.pdf', ['classroom' => $classroom, 'term' => 'mid']))->assertOk();
});

test('operator mengisi Nilai KKTP per mapel per tingkat; kosong menghapus', function (): void {
    ['classroom' => $classroom, 'admin' => $admin] = printSetup();
    $subject = Subject::query()->where('unit_id', $classroom->unit_id)->firstOrFail();

    $this->actingAs($admin)->get(route('admin.report-settings.kktp', ['unit_id' => $classroom->unit_id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/report-settings/kktp')->where('grades', [$classroom->grade]));

    $this->put(route('admin.report-settings.kktp.update'), [
        'unit_id' => $classroom->unit_id,
        'entries' => [['subject_id' => $subject->id, 'grade' => $classroom->grade, 'kktp' => 75]],
    ])->assertSessionHasNoErrors();
    expect(ReportKktpDefault::query()->value('kktp'))->toBe(75);

    $this->put(route('admin.report-settings.kktp.update'), [
        'unit_id' => $classroom->unit_id,
        'entries' => [['subject_id' => $subject->id, 'grade' => $classroom->grade, 'kktp' => null]],
    ])->assertSessionHasNoErrors();
    expect(ReportKktpDefault::query()->count())->toBe(0);

    $other = Subject::factory()->create();
    $this->put(route('admin.report-settings.kktp.update'), [
        'unit_id' => $classroom->unit_id,
        'entries' => [['subject_id' => $other->id, 'grade' => '1', 'kktp' => 70]],
    ])->assertStatus(422);
});
