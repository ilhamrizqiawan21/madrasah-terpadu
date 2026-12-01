<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\ReportHomeroomRecord;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * @return array{assignment: TeachingAssignment, classroom: Classroom, teacher: User, homeroom: User, students: list<Student>}
 */
function importSetup(): array
{
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $homeroom = User::factory()->create();
    $homeroom->assignRole(RoleEnum::Teacher->value);
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '4-A', 'grade' => '4', 'homeroom_teacher_id' => $homeroom->id]);
    $assignment = TeachingAssignment::factory()->create([
        'user_id' => $teacher->id, 'subject_id' => Subject::factory()->create(['unit_id' => $unit->id])->id,
        'classroom_id' => $classroom->id, 'academic_year_id' => $year->id,
    ]);
    $students = [];
    foreach (['Budi', 'Aisyah', 'Citra', 'Dodi', 'Euis'] as $name) {
        $student = Student::factory()->for($unit)->create(['name' => $name, 'status' => StudentStatus::Active]);
        Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
        $students[] = $student;
    }

    return compact('assignment', 'classroom', 'teacher', 'homeroom', 'students');
}

/**
 * Berkas .xlsx dengan tata letak template (baris 1–2 keterangan, 3 header, data dari baris 4).
 *
 * @param  array<string, array{0: list<mixed>, 1: list<mixed>, 2: list<list<mixed>>}>  $sheets  nama → [baris1, baris2, data]
 */
function xlsx(array $sheets): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $first = true;
    foreach ($sheets as $name => [$row1, $row2, $rows]) {
        if (! $first) {
            $writer->addNewSheetAndMakeItCurrent();
        }
        $first = false;
        $writer->getCurrentSheet()->setName($name);
        $writer->addRow(Row::fromValues($row1));
        $writer->addRow(Row::fromValues($row2));
        $writer->addRow(Row::fromValues(['ID', 'NISN', 'Nama', 'L/P', 'Nilai']));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
    }
    $writer->close();

    return new UploadedFile($path, 'nilai.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

test('template sumatif berisi sheet per SUM plus sheet SUM baru; unggahan memperbarui nilai dan membuat SUM baru', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'students' => $s] = importSetup();
    $this->actingAs($teacher)->post(route('admin.report-grades.scopes.store', $assignment), ['summary' => 'Bersuci', 'kktp' => 70, 'include_in_mid' => true, 'scores' => [$s[0]->id => 60]])
        ->assertSessionHasNoErrors();

    $this->get(route('admin.report-grades.summative.template', $assignment))->assertOk()->assertDownload();

    $file = xlsx([
        'SUM1' => [['Ringkasan', 'Bersuci'], ['KKTP', 70], array_map(fn (Student $st) => [$st->id, '', $st->name, 'L', 80], $s)],
        'SUM2' => [['Ringkasan', 'Tata cara wudu'], ['KKTP', 75], array_map(fn (Student $st) => [$st->id, '', $st->name, 'L', '85,5'], $s)],
        'SUM3' => [['Ringkasan', ''], ['KKTP', 70], array_map(fn (Student $st) => [$st->id, '', $st->name, 'L', ''], $s)],
    ]);
    $this->post(route('admin.report-grades.summative.import', $assignment), ['file' => $file, 'term' => 'mid'])->assertSessionHasNoErrors();

    $scopes = AssessmentScope::query()->orderBy('sequence')->get();
    expect($scopes)->toHaveCount(2)
        ->and($scopes[1]->summary)->toBe('Tata cara wudu')
        ->and($scopes[1]->kktp)->toBe(75)
        ->and(SummativeScore::query()->where('assessment_scope_id', $scopes[0]->id)->where('student_id', $s[0]->id)->value('score'))->toBe('80.00')
        ->and(SummativeScore::query()->where('assessment_scope_id', $scopes[1]->id)->value('score'))->toBe('85.50');
});

test('unggahan dengan lebih dari 20% baris gagal dibatalkan seluruhnya', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'students' => $s] = importSetup();
    $rows = array_map(fn (Student $st) => [$st->id, '', $st->name, 'L', 80], $s);
    $rows[0][4] = 150;
    $rows[1][0] = 999999;

    $this->actingAs($teacher)->post(route('admin.report-grades.tests.import', $assignment), ['file' => xlsx(['STS' => [['x'], ['x'], $rows]]), 'term' => 'mid'])
        ->assertSessionHasErrors('file');
    expect(TestScore::query()->count())->toBe(0);

    // Satu baris gagal dari lima (20%) masih diterima; baris itu dilewati.
    $rows[1][0] = $s[1]->id;
    $this->post(route('admin.report-grades.tests.import', $assignment), ['file' => xlsx(['STS' => [['x'], ['x'], $rows]]), 'term' => 'mid'])
        ->assertSessionHasNoErrors();
    expect(TestScore::query()->count())->toBe(4);
});

test('guru lain tidak bisa mengunggah dan berkas bukan xlsx ditolak', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher] = importSetup();
    $stranger = User::factory()->create();
    $stranger->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($stranger)->post(route('admin.report-grades.tests.import', $assignment), ['file' => xlsx(['STS' => [[''], [''], []]]), 'term' => 'mid'])->assertForbidden();
    $this->actingAs($teacher)->post(route('admin.report-grades.tests.import', $assignment), ['file' => UploadedFile::fake()->create('nilai.csv', 1, 'text/csv'), 'term' => 'mid'])
        ->assertSessionHasErrors('file');
});

test('wali kelas mengunggah kehadiran & catatan dari template', function (): void {
    ['classroom' => $classroom, 'homeroom' => $homeroom, 'students' => $s] = importSetup();
    $this->actingAs($homeroom)->get(route('admin.report-classes.records.template', ['classroom' => $classroom, 'term' => 'mid']))->assertOk()->assertDownload();

    $path = tempnam(sys_get_temp_dir(), 'kh').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues(['Kehadiran']));
    $writer->addRow(Row::fromValues(['']));
    $writer->addRow(Row::fromValues(['ID', 'NISN', 'Nama', 'Sakit', 'Izin', 'Alpa', 'Catatan']));
    foreach ($s as $i => $st) {
        $writer->addRow(Row::fromValues([$st->id, '', $st->name, $i, 0, 1, "Catatan {$st->name}"]));
    }
    $writer->close();

    $this->post(route('admin.report-classes.records.import', $classroom), [
        'file' => new UploadedFile($path, 'k.xlsx', null, null, true), 'term' => 'mid',
    ])->assertSessionHasNoErrors();

    $record = ReportHomeroomRecord::query()->where('student_id', $s[2]->id)->firstOrFail();
    expect($record->sick)->toBe(2)->and($record->absent)->toBe(1)->and($record->note)->toBe('Catatan Citra');
});

test('sampul dan identitas peserta didik dicetak per siswa dan per kelas', function (): void {
    ['classroom' => $classroom, 'homeroom' => $homeroom, 'students' => $s] = importSetup();
    $this->actingAs($homeroom);

    foreach (['sampul', 'identitas'] as $jenis) {
        $this->get(route('admin.report-classes.identity', ['classroom' => $classroom, 'term' => 'mid', 'jenis' => $jenis, 'student_id' => $s[0]->id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('admin.report-classes.identity', ['classroom' => $classroom, 'term' => 'mid', 'jenis' => $jenis]))->assertOk();
    }
    $this->get(route('admin.report-classes.identity', ['classroom' => $classroom, 'term' => 'mid', 'jenis' => 'sampul', 'student_id' => Student::factory()->create()->id]))
        ->assertNotFound();
});

test('pemantauan tidak menampilkan rombel tanpa wali kelas dan tanpa mapel', function (): void {
    ['classroom' => $classroom] = importSetup();
    Classroom::factory()->for($classroom->unit)->for($classroom->academicYear)->create(['name' => '4-B', 'homeroom_teacher_id' => null]);
    $head = User::factory()->create();
    $head->assignRole(RoleEnum::UnitHead->value);

    $this->actingAs($head)->get(route('admin.report-monitor.dashboard'))
        ->assertInertia(fn (Assert $page) => $page->has('classes', 1)->where('classes.0.name', '4-A')->where('stats.classes', 1));
});
