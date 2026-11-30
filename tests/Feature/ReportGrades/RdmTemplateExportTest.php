<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Enums\Semester;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * Isi semua sheet sebagai [nama sheet => [baris => [nilai sel]]] (baris 1-based).
 *
 * @return array<string, array<int, list<mixed>>>
 */
function readWorkbook(string $path): array
{
    // Baris kosong dipertahankan agar nomor baris sama dengan di Excel.
    $options = new Options(SHOULD_PRESERVE_EMPTY_ROWS: true);
    $reader = new Reader($options);
    $reader->open($path);
    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $number => $row) {
            $sheets[$sheet->getName()][$number] = $row->toArray();
        }
    }
    $reader->close();

    return $sheets;
}

/**
 * @return array{assignment: TeachingAssignment, teacher: User}
 */
function rdmSetup(Semester $semester = Semester::Ganjil): array
{
    $unit = Unit::factory()->create(['code' => 'MTS']);
    $year = AcademicYear::factory()->active()->create(['semester' => $semester]);
    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => 'VII.A']);
    $subject = Subject::factory()->create(['unit_id' => $unit->id, 'name' => 'Ilmu Pengetahuan Sosial']);
    $assignment = TeachingAssignment::factory()->create([
        'user_id' => $teacher->id, 'subject_id' => $subject->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id,
    ]);

    $zaki = Student::factory()->for($unit)->create(['name' => 'ZAKI', 'nis' => '230009', 'nisn' => '0101477189', 'status' => StudentStatus::Active]);
    $aidil = Student::factory()->for($unit)->create(['name' => 'AIDIL ADHA', 'nis' => '230007', 'nisn' => '0012345678', 'status' => StudentStatus::Active]);
    foreach ([$zaki, $aidil] as $student) {
        Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
    }

    $lm1 = AssessmentScope::query()->create(['teaching_assignment_id' => $assignment->id, 'sequence' => 1, 'summary' => 'Interaksi sosial', 'kktp' => 70]);
    $lm2 = AssessmentScope::query()->create(['teaching_assignment_id' => $assignment->id, 'sequence' => 2, 'summary' => '=Keragaman', 'kktp' => 70]);
    SummativeScore::query()->create(['assessment_scope_id' => $lm1->id, 'student_id' => $zaki->id, 'score' => 85]);
    SummativeScore::query()->create(['assessment_scope_id' => $lm1->id, 'student_id' => $aidil->id, 'score' => 79.98]);
    SummativeScore::query()->create(['assessment_scope_id' => $lm2->id, 'student_id' => $zaki->id, 'score' => null]);
    TestScore::query()->create(['teaching_assignment_id' => $assignment->id, 'student_id' => $aidil->id, 'term' => 'mid', 'score' => 90]);
    TestScore::query()->create(['teaching_assignment_id' => $assignment->id, 'student_id' => $aidil->id, 'term' => 'final', 'score' => 88]);

    return compact('assignment', 'teacher');
}

test('ekspor sumatif memakai tata letak template RDM: satu sheet SUM per lingkup materi, header baris 6, data mulai baris 7, urut nama', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher] = rdmSetup();

    $response = $this->actingAs($teacher)->get(route('admin.report-grades.export-rdm', ['assignment' => $assignment, 'jenis' => 'sumatif']));
    $response->assertOk()->assertDownload('RDM_Sumatif_VII.A_Ilmu_Pengetahuan_Sosial.xlsx');

    $book = readWorkbook($response->getFile()->getPathname());

    expect(array_keys($book))->toBe(['SUM 1', 'SUM 2'])
        ->and($book['SUM 1'][1][0])->toBe('Template Nilai Sumatif')
        ->and(array_slice($book['SUM 1'][2], 0, 5))->toBe(['Nama', 'Sumatif 1', '', 'Kelas/Mapel:', 'VII.A/Ilmu Pengetahuan Sosial'])
        ->and(array_slice($book['SUM 1'][3], 0, 2))->toBe(['Materi', 'Interaksi sosial'])
        ->and($book['SUM 1'][6])->toBe(['No', 'ID Siswa', 'NIS', 'Nisn', 'Nama', 'Nilai'])
        ->and($book['SUM 1'][7])->toBe([1, '', '230007', '0012345678', 'AIDIL ADHA', 79.98])
        ->and($book['SUM 1'][8])->toBe([2, '', '230009', '0101477189', 'ZAKI', 85])
        // Nilai kosong tetap kosong (bukan 0); awalan rumus dinetralkan.
        ->and($book['SUM 2'][8][5])->toBe('')
        ->and($book['SUM 2'][3][1])->toBe("'=Keragaman");
});

test('ekspor tes memakai sheet STS 1 untuk rapor tengah dan SAT 1 untuk akhir semester genap', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher] = rdmSetup(Semester::Genap);

    $mid = readWorkbook($this->actingAs($teacher)
        ->get(route('admin.report-grades.export-rdm', ['assignment' => $assignment, 'jenis' => 'tes', 'term' => 'mid']))
        ->assertOk()->getFile()->getPathname());
    $final = readWorkbook($this->actingAs($teacher)
        ->get(route('admin.report-grades.export-rdm', ['assignment' => $assignment, 'jenis' => 'tes', 'term' => 'final']))
        ->assertOk()->getFile()->getPathname());

    expect(array_keys($mid))->toBe(['STS 1'])
        ->and($mid['STS 1'][1][0])->toBe('Template STS')
        ->and($mid['STS 1'][7][5])->toBe(90)
        ->and($mid['STS 1'][8][5])->toBe('')
        ->and(array_keys($final))->toBe(['SAT 1'])
        ->and($final['SAT 1'][7][5])->toBe(88);
});

test('ekspor RDM menolak guru yang tidak mengajar dan jenis yang tidak dikenal', function (): void {
    ['assignment' => $assignment, 'teacher' => $teacher] = rdmSetup();
    $stranger = User::factory()->create();
    $stranger->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($stranger)->get(route('admin.report-grades.export-rdm', ['assignment' => $assignment, 'jenis' => 'sumatif']))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.report-grades.export-rdm', ['assignment' => $assignment, 'jenis' => 'lain']))->assertSessionHasErrors('jenis');
});
