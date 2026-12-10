<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\GradeSubmission;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * @return array{assignment: TeachingAssignment, teacher: User, students: list<Student>}
 */
function rdmImportSetup(): array
{
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '4-A', 'grade' => '4']);
    $assignment = TeachingAssignment::factory()->create([
        'user_id' => $teacher->id, 'subject_id' => Subject::factory()->create(['unit_id' => $unit->id, 'name' => 'Bahasa Indonesia'])->id,
        'classroom_id' => $classroom->id, 'academic_year_id' => $year->id,
    ]);
    $students = [];
    foreach ([['Siswa Satu', '910001', '0900000001'], ['Siswa Dua', '910002', '0900000002'], ['Siswa Tiga', '910003', '0900000003'], ['Siswa Empat', '910004', '0900000004'], ['Siswa Lima', '910005', '0900000005']] as [$name, $nis, $nisn]) {
        $student = Student::factory()->for($unit)->create(['name' => $name, 'nis' => $nis, 'nisn' => $nisn, 'status' => StudentStatus::Active]);
        Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
        $students[] = $student;
    }

    return compact('assignment', 'teacher', 'students');
}

/**
 * Berkas bertata letak template RDM: baris 1–5 keterangan, header baris 6, data mulai baris 7.
 *
 * @param  array<string, array{topic: string, kktp: int|null, rows: list<list<mixed>>}>  $sheets  nama sheet → isi
 */
function rdmFile(array $sheets): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'rdmimp').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $first = true;
    foreach ($sheets as $name => $sheet) {
        if (! $first) {
            $writer->addNewSheetAndMakeItCurrent();
        }
        $first = false;
        $writer->getCurrentSheet()->setName($name);
        $writer->addRow(Row::fromValues(['Template Nilai']));
        $writer->addRow(Row::fromValues(['Nama', 'x', '', 'Kelas/Mapel:', '4-A/Bahasa Indonesia']));
        $writer->addRow(Row::fromValues(['Materi', $sheet['topic']]));
        $writer->addRow(Row::fromValues(['']));
        $writer->addRow(Row::fromValues(['KKTP', $sheet['kktp'] ?? '']));
        $writer->addRow(Row::fromValues(['No', 'ID Siswa', 'NIS', 'Nisn', 'Nama', 'Nilai']));
        foreach ($sheet['rows'] as $i => $row) {
            $writer->addRow(Row::fromValues([$i + 1, 'token', ...$row]));
        }
    }
    $writer->close();

    return new UploadedFile($path, 'rdm.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

/** @param  list<Student>  $students */
function rdmRows(array $students, mixed $score): array
{
    return array_map(fn (Student $s): array => [$s->nis, $s->nisn, $s->name, $score], $students);
}

test('periksa berkas RDM tidak menyimpan apa pun; simpan membuat SUM baru, memperbarui SUM lama, dan mengisi tes', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'students' => $s] = rdmImportSetup();
    $old = AssessmentScope::query()->create(['teaching_assignment_id' => $assignment->id, 'sequence' => 1, 'summary' => 'Teks narasi', 'kktp' => 70, 'include_in_mid' => true]);
    SummativeScore::query()->create(['assessment_scope_id' => $old->id, 'student_id' => $s[4]->id, 'score' => 77]);

    $file = rdmFile([
        'SUM 1' => ['topic' => 'Abaikan', 'kktp' => null, 'rows' => rdmRows(array_slice($s, 0, 4), 90)],
        'SUM 2' => ['topic' => 'Teks eksposisi', 'kktp' => 75, 'rows' => rdmRows($s, '85,5')],
        'SUM 3' => ['topic' => '', 'kktp' => null, 'rows' => rdmRows($s, '')],
        'STS 1' => ['topic' => 'STS', 'kktp' => null, 'rows' => rdmRows($s, 88)],
    ]);
    $url = route('admin.report-grades.rdm.import', $assignment);

    $this->actingAs($teacher)->post($url, ['file' => $file, 'term' => 'mid', 'commit' => 0])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('rdm_preview.saved', 14)
        ->assertInertiaFlash('rdm_preview.created', 1);
    expect(AssessmentScope::query()->count())->toBe(1)
        ->and(SummativeScore::query()->count())->toBe(1)
        ->and(TestScore::query()->count())->toBe(0);

    $this->post($url, ['file' => $file, 'term' => 'mid', 'commit' => 1])->assertSessionHasNoErrors();

    $scopes = AssessmentScope::query()->orderBy('sequence')->get();
    expect($scopes)->toHaveCount(2)
        ->and($scopes[0]->summary)->toBe('Teks narasi')
        ->and($scopes[1]->summary)->toBe('Teks eksposisi')
        ->and($scopes[1]->kktp)->toBe(75)
        ->and($scopes[1]->include_in_mid)->toBeTrue()
        ->and(SummativeScore::query()->where('assessment_scope_id', $scopes[0]->id)->where('student_id', $s[0]->id)->value('score'))->toBe('90.00')
        // Sel kosong di RDM tidak menghapus nilai lama.
        ->and(SummativeScore::query()->where('assessment_scope_id', $scopes[0]->id)->where('student_id', $s[4]->id)->value('score'))->toBe('77.00')
        ->and(SummativeScore::query()->where('assessment_scope_id', $scopes[1]->id)->where('student_id', $s[2]->id)->value('score'))->toBe('85.50')
        ->and(TestScore::query()->where('term', 'mid')->count())->toBe(5)
        ->and(TestScore::query()->where('student_id', $s[1]->id)->value('score'))->toBe('88.00');
});

test('siswa dicocokkan lewat NISN meski nol di depan hilang, dan lewat NIS bila NISN kosong', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'students' => $s] = rdmImportSetup();

    $rows = [
        [$s[0]->nis, (int) $s[0]->nisn, $s[0]->name, 81],   // Excel membuang nol di depan
        ['', $s[1]->nisn, $s[1]->name, 82],
        [$s[2]->nis, '', $s[2]->name, 83],                  // hanya NIS
        [$s[3]->nis, $s[3]->nisn, $s[3]->name, 84],
        ['999999', '9999999999', 'Orang Asing', 85],        // tidak dikenal (1 dari 5 = 20%, masih diterima)
    ];
    $this->actingAs($teacher)->post(route('admin.report-grades.rdm.import', $assignment), [
        'file' => rdmFile(['SAS 1' => ['topic' => '', 'kktp' => null, 'rows' => $rows]]), 'term' => 'final', 'commit' => 1,
    ])->assertSessionHasNoErrors();

    $scores = TestScore::query()->where('term', 'final')->pluck('score', 'student_id');
    expect($scores)->toHaveCount(4)
        ->and($scores[$s[0]->id])->toBe('81.00')
        ->and($scores[$s[1]->id])->toBe('82.00')
        ->and($scores[$s[2]->id])->toBe('83.00');
});

test('berkas milik kelas lain (lebih dari 20% siswa tidak cocok) ditolak tanpa menyimpan', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher] = rdmImportSetup();
    $strangers = [['1', '1111111111', 'A', 80], ['2', '2222222222', 'B', 80], ['3', '3333333333', 'C', 80]];

    $this->actingAs($teacher)->post(route('admin.report-grades.rdm.import', $assignment), [
        'file' => rdmFile(['SUM 1' => ['topic' => 'x', 'kktp' => null, 'rows' => $strangers]]), 'term' => 'mid', 'commit' => 1,
    ])->assertSessionHasErrors('file');

    expect(AssessmentScope::query()->count())->toBe(0);
});

test('nilai yang sudah dikirim tidak bisa ditimpa lewat impor RDM, dan guru lain ditolak', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher, 'students' => $s] = rdmImportSetup();
    GradeSubmission::query()->create(['teaching_assignment_id' => $assignment->id, 'term' => 'mid', 'submitted_by' => $teacher->id, 'submitted_at' => now()]);
    $file = rdmFile(['STS 1' => ['topic' => '', 'kktp' => null, 'rows' => rdmRows($s, 90)]]);
    $url = route('admin.report-grades.rdm.import', $assignment);

    $this->actingAs($teacher)->post($url, ['file' => $file, 'term' => 'mid', 'commit' => 1])->assertSessionHasErrors('entries');
    expect(TestScore::query()->count())->toBe(0);

    $stranger = User::factory()->create();
    $stranger->assignRole(RoleEnum::Teacher->value);
    $this->actingAs($stranger)->post($url, ['file' => $file, 'term' => 'mid', 'commit' => 1])->assertForbidden();
});
