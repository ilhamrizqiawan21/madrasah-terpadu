<?php

declare(strict_types=1);

use App\Enums\AttendanceDecider;
use App\Enums\AttendanceStatus;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\AttendanceDay;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\GradeSubmission;
use App\Models\ReportHomeroomRecord;
use App\Models\ReportLock;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Support\Navigation;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-10-01 10:00', 'Asia/Makassar'));
});

/**
 * @return array{classroom: Classroom, homeroom: User, admin: User, assignments: list<TeachingAssignment>, student: Student}
 */
function classSetup(): array
{
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create(['starts_on' => '2026-07-13', 'ends_on' => '2026-12-19']);
    $homeroom = User::factory()->create();
    $homeroom->assignRole(RoleEnum::Teacher->value);
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '3-A', 'homeroom_teacher_id' => $homeroom->id]);

    $assignments = [];
    foreach (['Fikih', 'Matematika'] as $name) {
        $assignments[] = TeachingAssignment::factory()->create([
            'subject_id' => Subject::factory()->create(['unit_id' => $unit->id, 'name' => $name])->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
        ]);
    }

    $student = Student::factory()->for($unit)->create(['name' => 'Salma', 'status' => StudentStatus::Active]);
    Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);

    return compact('classroom', 'homeroom', 'admin', 'assignments', 'student');
}

test('ketidakhadiran terisi otomatis dari presensi harian semester berjalan sampai disimpan wali kelas', function (): void {
    ['classroom' => $classroom, 'homeroom' => $homeroom, 'student' => $student] = classSetup();
    foreach ([['2026-08-03', AttendanceStatus::Sick], ['2026-08-04', AttendanceStatus::Sick], ['2026-08-05', AttendanceStatus::Excused], ['2026-09-01', AttendanceStatus::Absent], ['2026-09-02', AttendanceStatus::Present], ['2026-06-01', AttendanceStatus::Absent]] as [$date, $status]) {
        AttendanceDay::query()->create(['student_id' => $student->id, 'school_date' => $date, 'status' => $status, 'decided_by' => AttendanceDecider::cases()[0]]);
    }

    $this->actingAs($homeroom)->get(route('admin.report-classes.records'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/report-classes/records')
            ->where('classroom.name', '3-A')
            ->where('rows.0.sick', 2)
            ->where('rows.0.permit', 1)
            ->where('rows.0.absent', 1)
            ->where('rows.0.saved', false));

    $this->actingAs($homeroom)->put(route('admin.report-classes.records.update', $classroom), [
        'term' => 'mid',
        'entries' => [['student_id' => $student->id, 'sick' => 3, 'permit' => 1, 'absent' => 0, 'note' => 'Tingkatkan semangat membaca.']],
    ])->assertSessionHasNoErrors();

    $record = ReportHomeroomRecord::query()->firstOrFail();
    expect($record->sick)->toBe(3)
        ->and($record->note)->toBe('Tingkatkan semangat membaca.')
        ->and(AuditLog::query()->where('action', 'report_homeroom.saved')->exists())->toBeTrue();
});

test('bukan wali kelas rombel itu ditolak dan tidak melihat rombel', function (): void {
    ['classroom' => $classroom, 'student' => $student] = classSetup();
    $other = User::factory()->create();
    $other->assignRole(RoleEnum::Teacher->value);

    foreach (['records', 'status', 'print'] as $page) {
        $this->actingAs($other)->get(route("admin.report-classes.{$page}"))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('classrooms', 0));
    }
    $this->actingAs($other)->get(route('admin.report-classes.pdf', ['classroom' => $classroom, 'term' => 'mid']))->assertForbidden();
    $this->actingAs($other)->put(route('admin.report-classes.records.update', $classroom), [
        'term' => 'mid', 'entries' => [['student_id' => $student->id, 'sick' => 0, 'permit' => 0, 'absent' => 0]],
    ])->assertForbidden();
    $this->actingAs($other)->post(route('admin.report-classes.lock', $classroom), ['term' => 'mid'])->assertForbidden();
});

test('kunci ditolak bila ada mapel belum terkirim, lalu kunci menolak ubah catatan sampai wali kelas membukanya', function (): void {
    ['classroom' => $classroom, 'homeroom' => $homeroom, 'admin' => $admin, 'assignments' => [$fikih, $mtk], 'student' => $student] = classSetup();
    GradeSubmission::query()->create(['teaching_assignment_id' => $fikih->id, 'term' => 'mid', 'submitted_by' => $admin->id, 'submitted_at' => now()]);

    $this->actingAs($homeroom)->post(route('admin.report-classes.lock', $classroom), ['term' => 'mid'])
        ->assertSessionHasErrors(['lock' => 'Belum semua mapel mengirim nilai: Matematika.']);

    GradeSubmission::query()->create(['teaching_assignment_id' => $mtk->id, 'term' => 'mid', 'submitted_by' => $admin->id, 'submitted_at' => now()]);
    $this->actingAs($homeroom)->post(route('admin.report-classes.lock', $classroom), ['term' => 'mid'])->assertSessionHasNoErrors();
    expect(ReportLock::query()->count())->toBe(1);

    $this->actingAs($homeroom)->put(route('admin.report-classes.records.update', $classroom), [
        'term' => 'mid', 'entries' => [['student_id' => $student->id, 'sick' => 1, 'permit' => 0, 'absent' => 0]],
    ])->assertSessionHasErrors('lock');

    // Rapor akhir semester tidak ikut terkunci oleh kunci STS.
    $this->actingAs($homeroom)->put(route('admin.report-classes.records.update', $classroom), [
        'term' => 'final', 'entries' => [['student_id' => $student->id, 'sick' => 1, 'permit' => 0, 'absent' => 0]],
    ])->assertSessionHasNoErrors();

    // rapor-sts FR-WAL-05: wali kelas (atau operator) membuka kunci kelasnya.
    $this->actingAs($homeroom)->delete(route('admin.report-classes.unlock', $classroom), ['term' => 'mid'])->assertSessionHasNoErrors();
    expect(ReportLock::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'report.unlocked')->exists())->toBeTrue();
});

test('jumlah ketidakhadiran negatif dan siswa di luar rombel ditolak', function (): void {
    ['classroom' => $classroom, 'homeroom' => $homeroom, 'student' => $student] = classSetup();

    $this->actingAs($homeroom)->put(route('admin.report-classes.records.update', $classroom), [
        'term' => 'mid', 'entries' => [['student_id' => $student->id, 'sick' => -1, 'permit' => 0, 'absent' => 0]],
    ])->assertSessionHasErrors('entries.0.sick');
    $this->actingAs($homeroom)->put(route('admin.report-classes.records.update', $classroom), [
        'term' => 'mid', 'entries' => [['student_id' => Student::factory()->create()->id, 'sick' => 0, 'permit' => 0, 'absent' => 0]],
    ])->assertSessionHasErrors('entries');
});

test('isi catatan massal hanya mengisi siswa yang catatannya masih kosong', function (): void {
    ['classroom' => $classroom, 'homeroom' => $homeroom, 'student' => $salma] = classSetup();
    $rafi = Student::factory()->for($classroom->unit)->create(['name' => 'Rafi', 'status' => StudentStatus::Active]);
    Enrollment::factory()->create(['student_id' => $rafi->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $classroom->academic_year_id]);
    $this->actingAs($homeroom)->put(route('admin.report-classes.records.update', $classroom), [
        'term' => 'mid', 'entries' => [['student_id' => $salma->id, 'sick' => 0, 'permit' => 0, 'absent' => 0, 'note' => 'Catatan khusus Salma.']],
    ])->assertSessionHasNoErrors();

    $this->post(route('admin.report-classes.records.batch-note', $classroom), ['term' => 'mid', 'note' => 'Pertahankan semangat belajarmu.'])
        ->assertSessionHasNoErrors();

    expect(ReportHomeroomRecord::query()->where('student_id', $salma->id)->value('note'))->toBe('Catatan khusus Salma.')
        ->and(ReportHomeroomRecord::query()->where('student_id', $rafi->id)->value('note'))->toBe('Pertahankan semangat belajarmu.');
});

test('status nilai menampilkan progres dan status kirim tiap mapel; wali kelas membatalkan kiriman dari sini', function (): void {
    ['classroom' => $classroom, 'homeroom' => $homeroom, 'admin' => $admin, 'assignments' => [$fikih]] = classSetup();
    GradeSubmission::query()->create(['teaching_assignment_id' => $fikih->id, 'term' => 'mid', 'submitted_by' => $admin->id, 'submitted_at' => now()]);

    $this->actingAs($homeroom)->get(route('admin.report-classes.status'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/report-classes/status')
            ->has('status.rows', 2)
            ->where('status.progress.submitted', 50)
            ->where('status.rows.0.subject', 'Fikih')
            ->where('status.rows.0.submitted', true)
            ->where('can.manage', true)
            ->where('lock', null));

    $this->delete(route('admin.report-grades.reopen', $fikih), ['term' => 'mid'])->assertSessionHasNoErrors();
    expect(GradeSubmission::query()->count())->toBe(0);
});

test('kepala madrasah hanya melihat: pemantauan, leger, kinerja guru, rapor; semua aksi ubah ditolak', function (): void {
    ['classroom' => $classroom, 'assignments' => [$fikih], 'student' => $student] = classSetup();
    $head = User::factory()->create();
    $head->assignRole(RoleEnum::UnitHead->value);
    $this->actingAs($head);

    $this->get(route('admin.report-monitor.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/report-monitor/dashboard')
            ->where('stats.total', 2)
            ->where('stats.submitted', 0)
            ->where('stats.teachers_pending', 2)
            ->has('classes', 1)
            ->has('pending', 2));
    $this->get(route('admin.report-monitor.ledger', ['mode' => 'summative']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('ledger.mode', 'summative')->has('ledger.rows', 1));
    $this->get(route('admin.report-monitor.teachers'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('rows', 2));
    $this->get(route('admin.report-monitor.export', ['format' => 'excel']))->assertOk();
    $this->get(route('admin.report-classes.print'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('classroom.id', $classroom->id)->where('can.publish', false));
    $this->get(route('admin.report-classes.ledger', ['classroom' => $classroom, 'term' => 'mid', 'format' => 'excel']))->assertOk();

    $this->post(route('admin.report-classes.lock', $classroom), ['term' => 'mid'])->assertForbidden();
    $this->put(route('admin.report-classes.records.update', $classroom), [
        'term' => 'mid', 'entries' => [['student_id' => $student->id, 'sick' => 0, 'permit' => 0, 'absent' => 0]],
    ])->assertForbidden();
    $this->post(route('admin.report-classes.publish', $classroom), ['term' => 'mid'])->assertForbidden();
    $this->delete(route('admin.report-grades.reopen', $fikih), ['term' => 'mid'])->assertForbidden();
    $this->get(route('admin.report-settings.kktp'))->assertForbidden();
    $this->get(route('admin.report-settings.print'))->assertForbidden();
});

test('menu rapor per role mengikuti rapor-sts dan menu unggah PDF e-rapor sudah tidak ada', function (): void {
    ['homeroom' => $homeroom, 'admin' => $admin] = classSetup();
    $head = User::factory()->create();
    $head->assignRole(RoleEnum::UnitHead->value);
    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);

    $labels = function (User $user): array {
        $group = collect(Navigation::forUser($user))->firstWhere('key', 'e-learning');

        return collect($group['items'] ?? [])->pluck('label')->intersect([
            'Penilaian Rapor', 'Kehadiran & Catatan', 'Status Nilai', 'Cetak Rapor', 'Pemantauan Nilai',
            'Rekap Nilai (Leger)', 'Kinerja Input Guru', 'Lihat Rapor', 'Nilai KKTP', 'Pengaturan Cetak', 'E-Rapor',
        ])->values()->all();
    };

    expect($labels($teacher))->toBe(['Penilaian Rapor'])
        ->and($labels($homeroom))->toBe(['Penilaian Rapor', 'Kehadiran & Catatan', 'Status Nilai', 'Cetak Rapor'])
        ->and($labels($head))->toBe(['Pemantauan Nilai', 'Rekap Nilai (Leger)', 'Kinerja Input Guru', 'Lihat Rapor'])
        ->and($labels($admin))->toBe(['Status Nilai', 'Cetak Rapor', 'Pemantauan Nilai', 'Rekap Nilai (Leger)', 'Kinerja Input Guru', 'Nilai KKTP', 'Pengaturan Cetak']);

    expect(Route::has('admin.report-cards.index'))->toBeFalse();
});
