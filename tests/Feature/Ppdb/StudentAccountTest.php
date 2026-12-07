<?php

declare(strict_types=1);

use App\Enums\ExamResultStatus;
use App\Enums\ExamSessionStatus;
use App\Enums\Feature;
use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\ExamSession;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\PaymentOrder;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\ReportCard;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use App\Services\Ppdb\PpdbService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-30 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->unit = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqomah']);
    $this->year = AcademicYear::factory()->active()->create([
        'name' => '2027/2028',
        'starts_on' => '2026-12-01',
        'ends_on' => '2028-06-30',
    ]);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'name' => 'Gelombang 1', 'quota' => 5,
        'form_fee' => 0, 'requirements' => 'KK', 'opens_on' => '2026-11-01', 'closes_on' => '2027-01-31', 'is_active' => true,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

function registerOnlineApplicant(array $extra = []): array
{
    test()->post(route('site.ppdb.store'), [
        'ppdb_wave_id' => test()->wave->id, 'name' => 'Ahmad Fauzan', 'gender' => 'L', 'birth_place' => 'Kolaka', 'birth_date' => '2020-03-15',
        'address' => 'Jl. Pemuda 1', 'father_name' => 'Ayah Fauzan', 'mother_name' => 'Ibu Fauzan', 'parent_phone' => '081234567890',
        'guardian_type' => 'father', 'consent' => '1', ...$extra,
    ])->assertRedirect(route('site.ppdb.registered'));

    return session('ppdb_registered');
}

test('daftar online membuat akun siswa dengan username nomor pendaftaran dan sandi tampil sekali', function (): void {
    $result = registerOnlineApplicant();

    $applicant = PpdbApplicant::query()->sole();
    $user = User::query()->where('username', PpdbService::studentUsername($applicant->registration_number))->sole();

    expect($result['student_account']['username'])->toBe('siswa.'.strtolower($applicant->registration_number))
        ->and($applicant->user_id)->toBe($user->id)
        ->and($user->hasRole(RoleEnum::Student->value))->toBeTrue()
        ->and($user->is_active)->toBeTrue()
        ->and(Hash::check($result['student_account']['password'], $user->password))->toBeTrue()
        ->and($user->hasAnyRole(RoleEnum::staff()))->toBeFalse();

    $this->get(route('site.ppdb.registered'))->assertOk()->assertSee('Akun calon siswa')->assertSee($result['student_account']['password']);
});

test('siswa masuk lewat nomor pendaftaran, diarahkan ke beranda siswa, dan tidak bisa membuka area staf atau wali', function (): void {
    $result = registerOnlineApplicant();
    $user = User::query()->where('username', $result['student_account']['username'])->sole();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('student.home'));
    $this->actingAs($user)->get(route('student.home'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('student/portal/home')
        ->where('applicant.registration_number', $result['registration_number'])
        ->where('applicant.converted', false));
    $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
    $this->actingAs($user)->get(route('guardian.home'))->assertForbidden();
});

test('siswa benar-benar bisa login dengan username dan sandi dari halaman sukses, dan wali tetap bisa masuk dengan NIS anaknya', function (): void {
    $result = registerOnlineApplicant();
    $account = $result['student_account'];

    $this->post(route('login.store'), ['email' => $account['username'], 'password' => $account['password']])->assertSessionHasNoErrors();
    $this->assertAuthenticated();
    expect(auth()->user()->hasRole(RoleEnum::Student->value))->toBeTrue();
    $this->post(route('logout'));

    // Wali masuk dengan NIS anak (ARCHITECTURE §9): akun siswa tidak boleh merebut identitas itu.
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    PpdbApplicant::query()->sole()->forceFill(['status' => PpdbApplicant::PAID, 'decision' => 'passed'])->save();
    app(PpdbService::class)->convert([PpdbApplicant::query()->sole()->id], null, $admin);
    $guardianUser = User::query()->where('username', '081234567890')->sole();
    $guardianUser->forceFill(['password' => 'sandi-wali-uji'])->save();

    $this->post(route('login.store'), ['email' => $result['registration_number'], 'password' => 'sandi-wali-uji'])->assertSessionHasNoErrors();
    expect(auth()->id())->toBe($guardianUser->id);
});

test('beranda siswa hanya untuk peran siswa', function (): void {
    $guardian = User::factory()->create();
    $guardian->assignRole(RoleEnum::Guardian->value);

    $this->actingAs($guardian)->get(route('student.home'))->assertForbidden();
});

test('konversi menautkan akun siswa ke data siswa dan beranda menampilkan NIS dan kelas', function (): void {
    $result = registerOnlineApplicant();
    $user = User::query()->where('username', $result['student_account']['username'])->sole();
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    PpdbApplicant::query()->sole()->forceFill(['status' => PpdbApplicant::PAID, 'decision' => 'passed'])->save();
    $classroom = Classroom::factory()->for($this->unit)->for($this->year)->create(['name' => '1-A']);
    app(PpdbService::class)->convert([PpdbApplicant::query()->sole()->id], $classroom->id, $admin);
    Carbon::setTestNow('2026-12-09 09:00:00');

    $student = Student::query()->where('nis', $result['registration_number'])->sole();
    expect($student->user_id)->toBe($user->id);

    $this->actingAs($user)->get(route('student.home'))->assertInertia(fn (Assert $page) => $page
        ->where('student.nis', $result['registration_number'])
        ->where('student.classroom', '1-A'));
});

test('mengarsipkan pendaftar yang belum membayar menonaktifkan dan melepaskan akun siswanya tanpa forceDelete', function (): void {
    $result = registerOnlineApplicant(['name' => 'Calon Hapus']);
    $this->wave->update(['form_fee' => 100000]);
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    $applicant = PpdbApplicant::query()->sole();
    $applicant->forceFill(['status' => PpdbApplicant::REGISTERED])->save();
    $userId = $applicant->user_id;

    app(PpdbService::class)->deleteApplicant($applicant, 'Pendaftar membatalkan pendaftaran', $admin);

    $archived = PpdbApplicant::withTrashed()->whereKey($applicant->id)->sole();
    $studentUser = User::withTrashed()->whereKey($userId)->sole();

    expect($archived->trashed())->toBeTrue()
        ->and($archived->user_id)->toBeNull()
        ->and($studentUser->is_active)->toBeFalse()
        ->and($studentUser->username)->toBeNull();
});

test('pendaftar dengan order pembayaran lunas tidak dapat diarsipkan dan order tetap tersimpan', function (): void {
    $result = registerOnlineApplicant(['name' => 'Calon Dengan Order']);
    $applicant = PpdbApplicant::query()->sole();
    $this->wave->update(['form_fee' => 100000]);
    $applicant->forceFill(['status' => PpdbApplicant::REGISTERED])->save();
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    $order = PaymentOrder::query()->create([
        'order_id' => 'PPD-DELETE-TEST', 'purpose' => PaymentOrderPurpose::PpdbFee,
        'ppdb_applicant_id' => $applicant->id, 'gross_amount' => 100000,
        'status' => PaymentOrderStatus::Paid, 'expires_at' => now()->addDay(), 'paid_at' => now(),
    ]);

    expect(fn () => app(PpdbService::class)->deleteApplicant($applicant, 'Alasan sah', $admin))
        ->toThrow(ValidationException::class);

    expect(PpdbApplicant::query()->whereKey($applicant->id)->exists())->toBeTrue()
        ->and(User::withTrashed()->where('username', $result['student_account']['username'])->exists())->toBeTrue()
        ->and(PaymentOrder::query()->whereKey($order->id)->exists())->toBeTrue();
});

test('beranda siswa menampilkan jadwal hari ini, tugas, nilai ujian CBT, dan rapor terbit saat fitur aktif', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 08:00:00', 'Asia/Makassar'));

    $result = registerOnlineApplicant(['name' => 'Siswa Portal']);
    $user = User::query()->where('username', $result['student_account']['username'])->sole();
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    PpdbApplicant::query()->sole()->forceFill(['status' => PpdbApplicant::PAID, 'decision' => 'passed'])->save();
    $classroom = Classroom::factory()->for($this->unit)->for($this->year)->create(['name' => '1-B']);
    app(PpdbService::class)->convert([PpdbApplicant::query()->sole()->id], $classroom->id, $admin);
    $this->travelTo(CarbonImmutable::parse('2026-12-02 08:00:00', 'Asia/Makassar')); // Rabu (weekday 3)
    $student = Student::query()->where('nis', $result['registration_number'])->sole();

    app(FeatureFlags::class)->update([
        Feature::LessonSchedule->value => true,
        Feature::Assignments->value => true,
        Feature::Cbt->value => true,
        Feature::ReportCards->value => true,
    ], $admin);

    $teacher = User::factory()->create(['name' => 'Ustadzah Lina']);
    $subject = Subject::query()->create(['unit_id' => $this->unit->id, 'code' => 'AQD', 'name' => 'Akidah Akhlak', 'is_active' => true]);
    $period = LessonPeriod::query()->create([
        'unit_id' => $this->unit->id,
        'name' => 'Jam 1',
        'starts_at' => '07:30',
        'ends_at' => '08:10',
        'sort_order' => 1,
        'is_break' => false,
    ]);
    LessonSchedule::query()->create([
        'classroom_id' => $classroom->id,
        'weekday' => 3,
        'lesson_period_id' => $period->id,
        'subject_id' => $subject->id,
        'teacher_id' => $teacher->id,
    ]);

    Assignment::query()->create([
        'classroom_id' => $classroom->id,
        'subject_id' => $subject->id,
        'teacher_id' => $teacher->id,
        'title' => 'Latihan Bab 1',
        'due_at' => '2026-12-05 12:00:00',
    ]);

    $exam = Exam::factory()->create([
        'subject_id' => $subject->id,
        'classroom_ids' => [$classroom->id],
        'teacher_id' => $teacher->id,
        'title' => 'UH Akidah 1',
        'show_result_to_guardian' => true,
    ]);
    $session = (new ExamSession)->forceFill([
        'exam_id' => $exam->id,
        'student_id' => $student->id,
        'device_type' => 'lab',
        'device_token' => 'test-device-token',
        'shuffle_seed' => 12345,
        'status' => ExamSessionStatus::Submitted,
        'started_at' => now()->subHour(),
        'deadline_at' => now()->subMinutes(10),
    ]);
    $session->save();
    ExamResult::query()->create([
        'exam_session_id' => $session->id,
        'auto_points' => 85,
        'max_points' => 100,
        'score' => 85,
        'status' => ExamResultStatus::Final,
        'computed_at' => now(),
    ]);

    ReportCard::query()->create([
        'student_id' => $student->id,
        'academic_year_id' => $this->year->id,
        'semester' => 'Ganjil',
        'file_path' => 'report-cards/test.pdf',
        'published_at' => now(),
        'uploaded_by' => $admin->id,
    ]);

    $this->actingAs($user)
        ->get(route('student.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/home')
            ->where('todaySchedule.0.subject', 'Akidah Akhlak')
            ->where('assignments.0.title', 'Latihan Bab 1')
            ->where('examResults.0.score', 85)
            ->where('reportCards.0.semester', 'Ganjil')
        );
});
