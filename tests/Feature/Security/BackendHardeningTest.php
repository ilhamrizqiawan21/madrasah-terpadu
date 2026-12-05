<?php

declare(strict_types=1);

use App\Enums\ExamDeviceMode;
use App\Enums\ExamQuestionType;
use App\Enums\ExamSessionStatus;
use App\Enums\ExamStatus;
use App\Enums\Feature;
use App\Enums\GuardianRelation;
use App\Enums\InvoiceStatus;
use App\Enums\PointCategory;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\ExamSession;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\PointRule;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\Behavior\BehaviorRecordService;
use App\Services\Billing\TransferProofService;
use App\Services\Cbt\ExamQuestionService;
use App\Services\Features\FeatureFlags;
use App\Services\Website\SiteContent;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('siswa tidak dapat mengakses gambar soal ujian tanpa sesi aktif', function (): void {
    Storage::fake(ExamQuestionService::DISK);

    $unit = Unit::factory()->create();
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->for($unit)->for($year)->create();
    $subject = Subject::factory()->for($unit)->create();
    $student = Student::factory()->for($unit)->create(['nis' => '2026901']);
    Enrollment::factory()->for($student)->for($classroom)->for($year)->create();

    $otherExam = Exam::factory()->for($subject)->create([
        'classroom_ids' => [$classroom->id],
        'status' => ExamStatus::Draft,
        'opens_at' => now()->addDay(),
        'closes_at' => now()->addDays(2),
        'device_modes' => [ExamDeviceMode::Lab->value],
    ]);

    Storage::disk(ExamQuestionService::DISK)->put('exam-questions/1/q1.png', 'fake-png-bytes');
    $question = ExamQuestion::factory()->for($otherExam)->create([
        'type' => ExamQuestionType::Mcq,
        'image_path' => 'exam-questions/1/q1.png',
    ]);

    Auth::guard('student')->login($student);

    // Tanpa sesi ujian aktif, akses gambar soal ditolak (404).
    $this->get(route('exam.questions.image', [$otherExam, $question]))
        ->assertNotFound();

    // Setelah memiliki sesi InProgress, gambar soal dapat diakses dengan header nosniff.
    (new ExamSession)->forceFill([
        'exam_id' => $otherExam->id,
        'student_id' => $student->id,
        'device_type' => ExamDeviceMode::Lab,
        'device_token' => bin2hex(random_bytes(16)),
        'shuffle_seed' => 12345,
        'status' => ExamSessionStatus::InProgress,
        'started_at' => now(),
        'deadline_at' => now()->addHour(),
    ])->save();

    $this->get(route('exam.questions.image', [$otherExam, $question]))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

test('percobaan login ujian dari satu ip tetap mengizinkan satu lab nat lalu membatasi lonjakan ekstrem', function (): void {
    // Simulasikan 40 siswa satu lab di balik NAT yang login hampir bersamaan: tidak boleh kena 429.
    for ($i = 1; $i <= 40; $i++) {
        $this->post(route('exam.login.store'), [
            'nis' => '9999'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
            'pin' => '000000',
        ])->assertSessionHasErrors('nis');
    }

    // Setelah melewati batas aman per IP (300/menit), permintaan berikutnya dibatasi (429).
    for ($i = 41; $i <= 300; $i++) {
        $this->post(route('exam.login.store'), [
            'nis' => '9999'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
            'pin' => '000000',
        ])->assertSessionHasErrors('nis');
    }

    $this->post(route('exam.login.store'), [
        'nis' => '9999999',
        'pin' => '000000',
    ])->assertStatus(429);
});

test('siteUrl menolak skema berbahaya seperti javascript dan data', function (): void {
    expect(SiteContent::siteUrl('javascript:alert(1)'))->toBe('#')
        ->and(SiteContent::siteUrl('  JAVASCRIPT:void(0)'))->toBe('#')
        ->and(SiteContent::siteUrl('data:text/html,<script>alert(1)</script>'))->toBe('#')
        ->and(SiteContent::siteUrl('vbscript:msgbox(1)'))->toBe('#')
        ->and(SiteContent::siteUrl('https://madrasah.sch.id/berita'))->toBe('https://madrasah.sch.id/berita')
        ->and(SiteContent::siteUrl('mailto:info@madrasah.sch.id'))->toBe('mailto:info@madrasah.sch.id')
        ->and(SiteContent::siteUrl('tel:+628123456789'))->toBe('tel:+628123456789')
        ->and(SiteContent::siteUrl('#kontak'))->toBe('#kontak')
        ->and(SiteContent::siteUrl('/ppdb'))->toEndWith('/ppdb');
});

test('foto pendaftar ppdb dikirim dengan header nosniff', function (): void {
    Storage::fake('local');

    $admin = User::factory()->withTwoFactor()->create();
    $admin->assignRole(Role::Admin->value);
    app(FeatureFlags::class)->update([
        Feature::Billing->value => true,
        Feature::Behavior->value => true,
        Feature::Cbt->value => true,
    ], $admin);

    $unit = Unit::factory()->create();
    $year = AcademicYear::factory()->active()->create();
    $wave = PpdbWave::query()->create([
        'unit_id' => $unit->id,
        'academic_year_id' => $year->id,
        'name' => 'Gelombang 1',
        'opens_on' => now()->subDay(),
        'closes_on' => now()->addMonth(),
        'quota' => 50,
        'form_fee' => 0,
        'is_active' => true,
    ]);

    Storage::disk('local')->put('ppdb/photos/test.jpg', 'fake-jpg');
    $applicant = new PpdbApplicant;
    $applicant->forceFill([
        'unit_id' => $unit->id,
        'ppdb_wave_id' => $wave->id,
        'registration_number' => 'PPDB-2026-0001',
        'name' => 'Calon Siswa',
        'gender' => 'L',
        'birth_place' => 'Kolaka',
        'birth_date' => '2019-01-01',
        'guardian_name' => 'Wali Calon',
        'guardian_phone' => '081234567890',
        'photo_path' => 'ppdb/photos/test.jpg',
        'status' => PpdbApplicant::REGISTERED,
    ])->save();

    $this->actingAs($admin)
        ->get(route('admin.ppdb.applicants.photo', $applicant))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

test('unggah gambar bernama .html disimpan dengan ekstensi MIME aman dan disajikan dengan nosniff', function (): void {
    Storage::fake('local');
    Storage::fake(ExamQuestionService::DISK);

    $unit = Unit::factory()->create();
    $year = AcademicYear::factory()->active()->create(['starts_on' => '2099-07-13']);
    $student = Student::factory()->for($unit)->create();
    $guardianUser = User::factory()->create();
    $guardianUser->assignRole(Role::Guardian->value);
    $guardian = Guardian::factory()->create(['user_id' => $guardianUser->id]);
    $student->guardians()->attach($guardian->id, ['relation' => GuardianRelation::Father->value, 'is_primary' => true]);

    $admin = User::factory()->withTwoFactor()->create();
    $admin->assignRole(Role::Admin->value);
    app(FeatureFlags::class)->update([
        Feature::Billing->value => true,
        Feature::Behavior->value => true,
        Feature::Cbt->value => true,
    ], $admin);

    // 1. Bukti transfer dengan nama file palsu .html
    $feeType = FeeType::factory()->for($unit)->create();
    $invoice = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $feeType->id,
        'amount' => 100_000,
        'adjustment_total' => 0,
        'paid_total' => 0,
        'status' => InvoiceStatus::Unpaid,
    ]);
    $spoofedProof = UploadedFile::fake()->image('xss.html', 10, 10);
    $proof = app(TransferProofService::class)->submit($guardian, $student, $invoice, $spoofedProof, 50_000);
    expect($proof->proof_path)->not->toEndWith('.html')
        ->and($proof->proof_path)->toMatch('/\.(png|jpg|jpeg)$/');

    $this->actingAs($admin)
        ->get(route('admin.transfer-proofs.file', $proof))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // 2. Bukti perilaku dengan nama file palsu .html
    $rule = PointRule::query()->create([
        'unit_id' => $unit->id,
        'code' => 'TEST-RULE-01',
        'name' => 'Aturan Uji',
        'category' => PointCategory::Violation,
        'points' => 5,
        'is_active' => true,
    ]);
    $spoofedEvidence = UploadedFile::fake()->image('payload.html', 10, 10);
    $records = app(BehaviorRecordService::class)->recordMany(
        actor: $admin,
        studentIds: [$student->id],
        rule: $rule,
        occurredOn: '2026-12-01',
        note: 'Uji keamanan',
        evidence: $spoofedEvidence,
    );
    expect($records[0]->evidence_path)->not->toEndWith('.html')
        ->and($records[0]->evidence_path)->toMatch('/\.(png|jpg|jpeg)$/');

    $this->actingAs($admin)
        ->get(route('admin.behavior.evidence', $records[0]))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // 3. Gambar soal CBT dengan nama file palsu .html
    $subject = Subject::factory()->for($unit)->create();
    $classroom = Classroom::factory()->for($unit)->for($year)->create();
    $exam = Exam::factory()->for($subject)->create([
        'classroom_ids' => [$classroom->id],
        'status' => ExamStatus::Draft,
        'opens_at' => now()->addDay(),
        'closes_at' => now()->addDays(2),
        'device_modes' => [ExamDeviceMode::Lab->value],
    ]);
    $spoofedQuestionImg = UploadedFile::fake()->image('evil.html', 10, 10);
    $question = app(ExamQuestionService::class)->create($exam, [
        'type' => ExamQuestionType::Mcq->value,
        'body' => 'Soal uji',
        'is_rtl' => false,
        'options' => [
            ['label' => 'A', 'body' => 'Benar'],
            ['label' => 'B', 'body' => 'Salah'],
        ],
        'answer_key' => ['correct' => 'A'],
    ], $spoofedQuestionImg, $admin);
    expect($question->image_path)->not->toEndWith('.html')
        ->and($question->image_path)->toMatch('/\.(png|jpg|jpeg)$/');

    $this->actingAs($admin)
        ->get(route('admin.cbt.questions.image', [$exam, $question]))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});
