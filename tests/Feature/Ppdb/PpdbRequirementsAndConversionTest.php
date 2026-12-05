<?php

declare(strict_types=1);

use App\Enums\BillingTargetType;
use App\Enums\FeeRecurrence;
use App\Enums\InvoiceStatus;
use App\Enums\PpdbDocumentStatus;
use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\CashBox;
use App\Models\CashEntry;
use App\Models\Classroom;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\PpdbApplicant;
use App\Models\PpdbApplicantAnswer;
use App\Models\PpdbApplicantDocument;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbWave;
use App\Models\PpdbWaveRequirement;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Billing\BillingRunService;
use App\Services\Ppdb\PpdbEntranceBillService;
use App\Services\Ppdb\PpdbEntrancePaymentService;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\Ppdb\PpdbRequirementPreset;
use App\Services\Ppdb\PpdbRequirementService;
use App\Services\Ppdb\PpdbService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00:00', 'Asia/Makassar'));
});

test('konversi menempatkan siswa pada tahun ajaran gelombang meskipun tahun itu belum aktif', function (): void {
    $fx = t2305Fixture();
    payT2305Entrance($fx['bill'], $fx['unit'], $fx['admin']);
    $fx['year']->update(['is_active' => false]);
    AcademicYear::factory()->active()->create();
    $this->actingAs($fx['admin'])->get(route('admin.ppdb.selection.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('classrooms.0.academic_year_id', $fx['year']->id)
            ->where('classrooms.0.is_current_year', false));
    app(PpdbService::class)->convert([$fx['applicant']->id], $fx['classroom']->id, $fx['admin']);
    expect(app(PpdbPortalService::class)->shouldShowPpdbPortal($fx['applicant']->fresh()))->toBeFalse();
    $this->actingAs($fx['studentUser'])->get(route('student.home'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('student/home'));
    $this->assertDatabaseHas('enrollments', [
        'student_id' => $fx['applicant']->fresh()->student_id,
        'academic_year_id' => $fx['year']->id,
        'classroom_id' => $fx['classroom']->id,
    ]);
});

test('rancangan MI dan RA dapat diedit sekolah dan mendukung calon siswa tanpa NISN atau sekolah asal', function (): void {
    $fx = t2305Fixture();
    foreach (['MI', 'RA'] as $unit) {
        $items = PpdbRequirementPreset::forUnit($unit);
        expect(collect($items)->firstWhere('key', 'nisn')['is_required'])->toBeFalse()
            ->and(collect($items)->firstWhere('key', 'sekolah_asal')['is_required'])->toBeFalse()
            ->and(collect($items)->where('type', 'file')->count())->toBe(4);
        $saved = app(PpdbRequirementService::class)->saveDefinitions($fx['wave']->fresh(), $items, $fx['admin']);
        expect($saved)->toHaveCount(count($items));
    }
});

function t2305Fixture(bool $withSpp = false): array
{
    $unit = Unit::factory()->create();
    $year = AcademicYear::factory()->create(['is_active' => true, 'starts_on' => '2027-07-01']);
    $classroom = Classroom::factory()->create(['unit_id' => $unit->id, 'academic_year_id' => $year->id]);

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    $studentUser = User::factory()->create();
    $studentUser->assignRole(Role::Student->value);

    $guardianUser = User::factory()->create();
    $guardianUser->assignRole(Role::Guardian->value);
    Guardian::factory()->create(['user_id' => $guardianUser->id, 'phone' => '081234567890']);

    $wave = PpdbWave::query()->create([
        'unit_id' => $unit->id,
        'academic_year_id' => $year->id,
        'name' => 'Gelombang Bertahap 1',
        'quota' => 20,
        'form_fee' => 150000,
        'flow' => PpdbFlow::Staged,
        'selection_booking_deadline' => '2027-01-09 23:59:59',
        'reregistration_deadline' => '2027-02-20',
        'opens_on' => '2027-01-01',
        'closes_on' => '2027-03-01',
        'is_active' => true,
    ]);

    $applicant = new PpdbApplicant;
    $applicant->forceFill([
        'unit_id' => $unit->id,
        'ppdb_wave_id' => $wave->id,
        'name' => 'Aisyah Pendaftar',
        'gender' => 'P',
        'parent_phone' => '081234567890',
        'guardian_type' => 'father',
        'father_name' => 'Bapak Aisyah',
        'registration_number' => 'PPDB-T2305-01',
        'status' => PpdbApplicant::PAID,
        'decision' => 'passed',
        'user_id' => $studentUser->id,
    ])->save();

    $spp = $withSpp ? FeeType::factory()->create(['unit_id' => $unit->id, 'default_amount' => 250000]) : null;
    app(PpdbEntranceBillService::class)->configureFee($wave, 2000000, $admin, sppFeeTypeId: $spp?->id);
    app(PpdbPortalService::class)->announceWave($wave, false, null, $admin);
    $bill = PpdbEntranceBill::query()->where('ppdb_applicant_id', $applicant->id)->firstOrFail();

    return compact('unit', 'year', 'classroom', 'admin', 'studentUser', 'guardianUser', 'wave', 'applicant', 'bill');
}

function payT2305Entrance(PpdbEntranceBill $bill, Unit $unit, User $admin): void
{
    $box = app(CashBoxService::class)->defaultFor($unit->id, CashBox::KIND_CASH);
    app(PpdbEntrancePaymentService::class)->payCash($bill, $box->id, $admin);
}

test('panitia mengatur definisi persyaratan berversi dan menolak lintas unit', function (): void {
    $fx = t2305Fixture();

    $otherUnit = Unit::factory()->create();
    $otherCommittee = User::factory()->create();
    $otherCommittee->assignRole(Role::UnitHead->value);
    StaffProfile::query()->create(['user_id' => $otherCommittee->id, 'unit_id' => $otherUnit->id]);

    $items = [
        ['key' => 'nik_siswa', 'label' => 'NIK Siswa', 'type' => 'text', 'is_required' => true, 'help_text' => '16 digit sesuai KK'],
        ['key' => 'akta_lahir', 'label' => 'Akta Kelahiran', 'type' => 'file', 'is_required' => true],
    ];

    $this->actingAs($otherCommittee)
        ->put(route('admin.ppdb.waves.requirements.update', $fx['wave']), ['items' => $items])
        ->assertForbidden();

    $this->actingAs($fx['admin'])
        ->put(route('admin.ppdb.waves.requirements.update', $fx['wave']), ['items' => $items])
        ->assertRedirect();

    expect(PpdbWaveRequirement::query()->where('ppdb_wave_id', $fx['wave']->id)->where('version', 1)->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'ppdb.requirements_configured')->exists())->toBeTrue();
});

test('perubahan definisi membuat versi baru tanpa merusak jawaban dan berkas pendaftar lama', function (): void {
    $fx = t2305Fixture();
    $reqService = app(PpdbRequirementService::class);
    $portalService = app(PpdbPortalService::class);

    $reqService->saveDefinitions($fx['wave'], [
        ['key' => 'nik_siswa', 'label' => 'NIK Siswa', 'type' => 'text', 'is_required' => true],
        ['key' => 'akta_lahir', 'label' => 'Akta Kelahiran', 'type' => 'file', 'is_required' => true],
    ], $fx['admin']);

    payT2305Entrance($fx['bill'], $fx['unit'], $fx['admin']);

    $reqService->saveAnswers($fx['applicant'], ['nik_siswa' => '7401010101180001'], $fx['studentUser']);
    $portalService->uploadDocument($fx['applicant'], 'akta_lahir', UploadedFile::fake()->create('akta.pdf', 100, 'application/pdf'), $fx['studentUser']);

    expect($fx['applicant']->fresh()->requirement_version)->toBe(1);

    // Panitia mengubah definisi gelombang -> naik ke versi 2
    $reqService->saveDefinitions($fx['wave']->fresh(), [
        ['key' => 'nik_siswa', 'label' => 'NIK Siswa', 'type' => 'text', 'is_required' => true],
        ['key' => 'nomor_kk', 'label' => 'Nomor KK', 'type' => 'text', 'is_required' => true],
        ['key' => 'kk_scan', 'label' => 'Scan Kartu Keluarga', 'type' => 'file', 'is_required' => true],
    ], $fx['admin']);

    expect($fx['wave']->fresh()->requirement_version)->toBe(2)
        ->and(PpdbWaveRequirement::query()->where('ppdb_wave_id', $fx['wave']->id)->where('version', 1)->count())->toBe(2)
        ->and(PpdbWaveRequirement::query()->where('ppdb_wave_id', $fx['wave']->id)->where('version', 2)->count())->toBe(3);

    // Pendaftar lama tetap memakai versi 1 beserta jawaban & berkasnya
    $summary = $reqService->summaryForApplicant($fx['applicant']->fresh());
    expect($summary['version'])->toBe(1)
        ->and($summary['text_items'][0]['value'])->toBe('7401010101180001')
        ->and($summary['file_items'][0]['key'])->toBe('akta_lahir')
        ->and($summary['file_items'][0]['document'])->not->toBeNull();
});

test('tahap persyaratan terkunci sebelum uang pangkal lunas untuk siswa, wali, panitia, dan URL daftar online', function (): void {
    $fx = t2305Fixture();
    $reqService = app(PpdbRequirementService::class);
    $reqService->saveDefinitions($fx['wave'], [
        ['key' => 'nik_siswa', 'label' => 'NIK Siswa', 'type' => 'text', 'is_required' => true],
        ['key' => 'akta_lahir', 'label' => 'Akta Kelahiran', 'type' => 'file', 'is_required' => true],
    ], $fx['admin']);

    // Siswa ditolak sebelum uang pangkal lunas
    $this->actingAs($fx['studentUser'])
        ->post(route('student.portal.requirements.answers'), ['answers' => ['nik_siswa' => '123456']])
        ->assertSessionHasErrors('requirements');

    $this->actingAs($fx['studentUser'])
        ->post(route('student.portal.documents.upload'), [
            'requirement' => 'akta_lahir',
            'document' => UploadedFile::fake()->create('akta.pdf', 100, 'application/pdf'),
        ])
        ->assertSessionHasErrors('requirements');

    // Wali ditolak sebelum uang pangkal lunas
    $this->actingAs($fx['guardianUser'])
        ->post(route('guardian.ppdb.answers.store', $fx['applicant']), ['answers' => ['nik_siswa' => '123456']])
        ->assertSessionHasErrors('requirements');

    $this->actingAs($fx['guardianUser'])
        ->post(route('guardian.ppdb.documents.upload', $fx['applicant']), [
            'requirement' => 'akta_lahir',
            'document' => UploadedFile::fake()->create('akta.pdf', 100, 'application/pdf'),
        ])
        ->assertSessionHasErrors('requirements');

    // Panitia atas nama juga ditolak sebelum uang pangkal lunas
    $this->actingAs($fx['admin'])
        ->post(route('admin.ppdb.applicants.answers.store', $fx['applicant']), ['answers' => ['nik_siswa' => '123456']])
        ->assertSessionHasErrors('requirements');

    $this->actingAs($fx['admin'])
        ->post(route('admin.ppdb.applicants.documents.upload', $fx['applicant']), [
            'requirement' => 'akta_lahir',
            'document' => UploadedFile::fake()->create('akta.pdf', 100, 'application/pdf'),
        ])
        ->assertSessionHasErrors('requirements');

    // Pendaftaran online lama tidak boleh mengunggah berkas di gelombang staged
    expect(fn () => app(PpdbService::class)->registerOnline([
        'ppdb_wave_id' => $fx['wave']->id,
        'name' => 'Pendaftar Baru',
        'gender' => 'L',
        'parent_phone' => '081299998888',
        'guardian_type' => 'father',
        'father_name' => 'Ayah Baru',
    ], null, ['Akta Kelahiran' => UploadedFile::fake()->create('akta.pdf', 100, 'application/pdf')]))
        ->toThrow(ValidationException::class);

    // Setelah batas reregistration_deadline, siswa/wali ditolak tapi panitia tetap boleh membantu setelah lunas
    payT2305Entrance($fx['bill'], $fx['unit'], $fx['admin']);
    $this->travelTo(CarbonImmutable::parse('2027-02-25 10:00:00', 'Asia/Makassar'));

    $this->actingAs($fx['studentUser'])
        ->post(route('student.portal.requirements.answers'), ['answers' => ['nik_siswa' => '7401010101180001']])
        ->assertSessionHasErrors('requirements');

    $this->actingAs($fx['admin'])
        ->post(route('admin.ppdb.applicants.answers.store', $fx['applicant']), ['answers' => ['nik_siswa' => '7401010101180001']])
        ->assertRedirect();

    expect(PpdbApplicantAnswer::query()->where('ppdb_applicant_id', $fx['applicant']->id)->where('requirement_key', 'nik_siswa')->value('value'))
        ->toBe('7401010101180001');
});

test('konversi bertahap menegakkan prasyarat penuh, mempertahankan berkas lama, dan mencegah tagihan uang pangkal ganda', function (): void {
    $fx = t2305Fixture();
    $reqService = app(PpdbRequirementService::class);
    $portalService = app(PpdbPortalService::class);
    $ppdbService = app(PpdbService::class);

    $reqService->saveDefinitions($fx['wave'], [
        ['key' => 'nik_siswa', 'label' => 'NIK Siswa', 'type' => 'text', 'is_required' => true],
        ['key' => 'akta_lahir', 'label' => 'Akta Kelahiran', 'type' => 'file', 'is_required' => true],
    ], $fx['admin']);

    // Simulasi berkas lama (tanpa requirement_key) yang sudah ada sebelum perubahan flow
    PpdbApplicantDocument::query()->create([
        'ppdb_applicant_id' => $fx['applicant']->id,
        'requirement' => 'Lampiran Lama',
        'requirement_key' => null,
        'original_name' => 'lama.pdf',
        'path' => 'ppdb/documents/lama.pdf',
        'mime_type' => 'application/pdf',
        'size' => 1024,
        'status' => PpdbDocumentStatus::Pending,
    ]);

    // 1. Konfirmasi daftar ulang saja tidak melunasi uang pangkal dan konversi tetap ditolak
    $fx['applicant']->forceFill(['reregistered_at' => now()])->save();
    expect(fn () => $ppdbService->convert([$fx['applicant']->id], $fx['classroom']->id, $fx['admin']))
        ->toThrow(ValidationException::class, 'uang pangkal belum lunas');

    // 2. Uang pangkal lunas, tapi isian & berkas belum lengkap -> konversi ditolak
    payT2305Entrance($fx['bill'], $fx['unit'], $fx['admin']);
    expect(fn () => $ppdbService->convert([$fx['applicant']->id], $fx['classroom']->id, $fx['admin']))
        ->toThrow(ValidationException::class, 'NIK Siswa');

    // 3. Isi jawaban teks & unggah berkas (masih pending) -> konversi tetap ditolak sampai accepted
    $reqService->saveAnswers($fx['applicant']->fresh(), ['nik_siswa' => '7401010101180001'], $fx['studentUser']);
    $doc = $portalService->uploadDocument($fx['applicant']->fresh(), 'akta_lahir', UploadedFile::fake()->create('akta.pdf', 100, 'application/pdf'), $fx['studentUser']);

    expect(fn () => $ppdbService->convert([$fx['applicant']->id], $fx['classroom']->id, $fx['admin']))
        ->toThrow(ValidationException::class, 'belum diterima panitia');

    // 4. Panitia menerima berkas -> konversi berhasil & berkas lama tetap utuh
    $portalService->reviewDocument($doc, PpdbDocumentStatus::Accepted, null, $fx['admin']);
    $summaryBefore = $reqService->summaryForApplicant($fx['applicant']->fresh());
    expect($summaryBefore['ready_for_conversion'])->toBeTrue()
        ->and($summaryBefore['legacy_documents'])->toHaveCount(1)
        ->and($summaryBefore['legacy_documents'][0]['original_name'])->toBe('lama.pdf');

    expect(fn () => $ppdbService->convert([$fx['applicant']->id], null, $fx['admin']))
        ->toThrow(ValidationException::class, 'Pilih rombel tujuan');
    $converted = $ppdbService->convert([$fx['applicant']->id], $fx['classroom']->id, $fx['admin']);
    expect($converted['converted'])->toBe(1);

    $applicant = $fx['applicant']->fresh();
    expect($applicant->status)->toBe(PpdbApplicant::CONVERTED)
        ->and($applicant->student_id)->not->toBeNull()
        ->and($applicant->entranceBill->paid_at)->not->toBeNull();

    // 5. Siswa lain di kelas yang sama (tidak lewat uang pangkal PPDB) tetap ditagih uang pangkal
    $otherStudent = Student::factory()->create(['unit_id' => $fx['unit']->id]);
    $otherStudent->enrollments()->create(['classroom_id' => $fx['classroom']->id, 'academic_year_id' => $fx['year']->id]);

    $entranceFeeType = FeeType::factory()->create([
        'unit_id' => $fx['unit']->id,
        'name' => 'Uang Pangkal MI',
        'category' => FeeType::CATEGORY_ENTRANCE,
        'recurrence' => FeeRecurrence::Once,
        'default_amount' => 2000000,
    ]);

    $billingRunService = app(BillingRunService::class);
    $preview = $billingRunService->preview([
        'fee_type_id' => $entranceFeeType->id,
        'target_type' => BillingTargetType::Classroom->value,
        'classroom_id' => $fx['classroom']->id,
        'period_from' => '2027-07-01',
        'period_to' => '2027-07-01',
        'due_date' => '2027-07-20',
        'amount' => 2000000,
    ]);

    $convertedPreview = collect($preview['items'])->firstWhere('student_id', $applicant->student_id);
    $otherPreview = collect($preview['items'])->firstWhere('student_id', $otherStudent->id);
    expect($convertedPreview['state'])->toBe('already_exists')
        ->and($convertedPreview['state_label'])->toBe('Uang pangkal PPDB lunas')
        ->and($otherPreview['state'])->toBe('will_create');

    $run = $billingRunService->execute($fx['admin'], [
        'fee_type_id' => $entranceFeeType->id,
        'target_type' => BillingTargetType::Classroom->value,
        'classroom_id' => $fx['classroom']->id,
        'period_from' => '2027-07-01',
        'period_to' => '2027-07-01',
        'due_date' => '2027-07-20',
        'amount' => 2000000,
    ]);

    expect($run->invoice_count)->toBe(1)
        ->and(Invoice::query()->where('student_id', $applicant->student_id)->where('fee_type_id', $entranceFeeType->id)->exists())->toBeFalse()
        ->and(Invoice::query()->where('student_id', $otherStudent->id)->where('fee_type_id', $entranceFeeType->id)->exists())->toBeTrue();

    // 6. Tagihan SPP biasa tetap terbit untuk siswa hasil konversi
    $sppFeeType = FeeType::factory()->create([
        'unit_id' => $fx['unit']->id,
        'name' => 'SPP MI',
        'category' => FeeType::CATEGORY_SPP,
        'recurrence' => FeeRecurrence::Monthly,
        'default_amount' => 250000,
    ]);

    $sppRun = $billingRunService->execute($fx['admin'], [
        'fee_type_id' => $sppFeeType->id,
        'target_type' => BillingTargetType::Classroom->value,
        'classroom_id' => $fx['classroom']->id,
        'period_from' => '2027-07-01',
        'period_to' => '2027-07-01',
        'due_day' => 10,
        'amount' => 250000,
    ]);

    expect($sppRun->invoice_count)->toBe(2)
        ->and(Invoice::query()->where('student_id', $applicant->student_id)->where('fee_type_id', $sppFeeType->id)->exists())->toBeTrue();
});

test('wali melengkapi persyaratan bertahap dari halaman persyaratan portal wali (ADR-056)', function (): void {
    Storage::fake('local');
    $fx = t2305Fixture();
    app(PpdbRequirementService::class)->saveDefinitions($fx['wave'], [
        ['key' => 'nik_siswa', 'label' => 'NIK Siswa', 'type' => 'text', 'is_required' => true],
        ['key' => 'akta_lahir', 'label' => 'Akta Kelahiran', 'type' => 'file', 'is_required' => true],
    ], $fx['admin']);
    $page = route('guardian.ppdb.requirements', $fx['applicant']);

    // Sebelum uang pangkal lunas: halaman tampil terkunci, kartu beranda belum menawarkan tombol.
    $this->actingAs($fx['guardianUser'])->get($page)->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('guardian/ppdb-requirements')
            ->where('requirementsSummary.unlocked', false));
    $this->actingAs($fx['guardianUser'])->get(route('guardian.home'))
        ->assertInertia(fn (AssertableInertia $p) => $p->where('ppdbApplicants.0.requirements_unlocked', false));

    payT2305Entrance($fx['bill'], $fx['unit'], $fx['admin']);

    $this->actingAs($fx['guardianUser'])->get(route('guardian.home'))
        ->assertInertia(fn (AssertableInertia $p) => $p->where('ppdbApplicants.0.requirements_unlocked', true));
    $this->actingAs($fx['guardianUser'])->get($page)
        ->assertInertia(fn (AssertableInertia $p) => $p->where('requirementsSummary.unlocked', true)
            ->where('requirementsSummary.file_items.0.key', 'akta_lahir'));

    $this->actingAs($fx['guardianUser'])
        ->post(route('guardian.ppdb.answers.store', $fx['applicant']), ['answers' => ['nik_siswa' => '7401010101180001']])
        ->assertSessionHasNoErrors();
    $this->actingAs($fx['guardianUser'])
        ->post(route('guardian.ppdb.documents.upload', $fx['applicant']), [
            'requirement' => 'akta_lahir',
            'document' => UploadedFile::fake()->create('akta.pdf', 100, 'application/pdf'),
        ])
        ->assertSessionHasNoErrors();

    $doc = PpdbApplicantDocument::query()->where('ppdb_applicant_id', $fx['applicant']->id)->sole();
    expect(PpdbApplicantAnswer::query()->where('ppdb_applicant_id', $fx['applicant']->id)->where('requirement_key', 'nik_siswa')->value('value'))
        ->toBe('7401010101180001');
    $this->actingAs($fx['guardianUser'])->get(route('guardian.ppdb.documents.download', $doc))->assertOk();

    // Wali lain tidak bisa membuka halaman maupun berkas anak ini.
    $stranger = User::factory()->create();
    $stranger->assignRole(Role::Guardian->value);
    Guardian::factory()->create(['user_id' => $stranger->id, 'phone' => '081200001111']);
    $this->actingAs($stranger)->get($page)->assertNotFound();
    $this->actingAs($stranger)->get(route('guardian.ppdb.documents.download', $doc))->assertNotFound();
});

test('konversi mencatat SPP lunas dan penagihan massal hanya membuat bulan berikutnya', function (): void {
    $fx = t2305Fixture(withSpp: true);
    payT2305Entrance($fx['bill'], $fx['unit'], $fx['admin']);
    $before = CashEntry::query()->count();
    app(PpdbService::class)->convert([$fx['applicant']->id], $fx['classroom']->id, $fx['admin']);

    $studentId = $fx['applicant']->fresh()->student_id;
    $first = Invoice::query()->where('student_id', $studentId)->sole();
    expect($first->status)->toBe(InvoiceStatus::Paid)
        ->and($first->period->toDateString())->toBe('2027-07-01')
        ->and($first->amount)->toBe(250000)
        ->and($first->paid_total)->toBe(250000)
        ->and(CashEntry::query()->count())->toBe($before);

    $billing = app(BillingRunService::class);
    $data = [
        'fee_type_id' => $fx['bill']->spp_fee_type_id,
        'target_type' => BillingTargetType::Classroom->value,
        'classroom_id' => $fx['classroom']->id,
        'period_from' => '2027-07-01',
        'period_to' => '2027-08-01',
        'due_day' => 10,
        'amount' => 300000,
    ];
    $preview = $billing->preview($data);
    expect(array_column($preview['items'], 'state'))->toBe(['already_exists', 'will_create']);
    $run = $billing->execute($fx['admin'], $data);
    expect($run->invoice_count)->toBe(1)
        ->and(Invoice::query()->where('student_id', $studentId)->count())->toBe(2)
        ->and(Invoice::query()->where('student_id', $studentId)->whereDate('period', '2027-08-01')->sole()->paid_total)->toBe(0);
});
