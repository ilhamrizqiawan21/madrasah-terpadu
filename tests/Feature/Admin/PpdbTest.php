<?php

declare(strict_types=1);

use App\Enums\PpdbFlow;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\CashEntry;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Ppdb\PpdbEntranceBillService;
use App\Services\Ppdb\PpdbEntrancePaymentService;
use App\Services\Ppdb\PpdbPortalService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->year = AcademicYear::factory()->active()->create(['starts_on' => '2099-07-13']);
});

function ppdbApplicantPayload(int $waveId, array $extra = []): array
{
    return [
        'ppdb_wave_id' => $waveId, 'name' => 'Calon Satu', 'gender' => 'L', 'birth_place' => 'Kolaka', 'birth_date' => '2019-05-01',
        'religion' => 'Islam', 'family_card_number' => '7401010101010001', 'address' => 'Jl. Pemuda',
        'father_name' => 'Ayah Satu', 'father_occupation' => 'Petani', 'mother_name' => 'Ibu Satu', 'mother_occupation' => 'IRT',
        'parent_phone' => '081234500001', 'guardian_type' => 'father', ...$extra,
    ];
}

test('alur PPDB: gelombang, daftar, bayar formulir ke buku kas, seleksi dengan kuota, konversi jadi siswa + wali', function (): void {
    $this->actingAs($this->admin)->post(route('admin.ppdb.waves.store'), [
        'unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'name' => 'Gelombang 2 - Reguler',
        'quota' => 1, 'form_fee' => 250000, 'requirements' => 'KK, Akta', 'is_active' => '1',
    ])->assertSessionHasNoErrors();
    $wave = PpdbWave::query()->sole();
    expect($wave->flow)->toBe(PpdbFlow::Staged);

    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.store'), ppdbApplicantPayload($wave->id))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.store'), ppdbApplicantPayload($wave->id, ['name' => 'Calon Dua', 'parent_phone' => '081234500002']))->assertSessionHasNoErrors();
    [$one, $two] = PpdbApplicant::query()->orderBy('id')->get()->all();
    expect($one->registration_number)->toBe('MI-0001')->and($two->registration_number)->toBe('MI-0002')
        ->and($one->status)->toBe('registered');

    // Konversi ditolak sebelum lulus & lunas.
    $this->actingAs($this->admin)->post(route('admin.ppdb.selection.convert'), ['applicant_ids' => [$one->id]])->assertSessionHasErrors('applicant_ids');

    // Bayar → masuk buku kas; batal → entri pembalik; bayar lagi.
    $cashBoxId = app(CashBoxService::class)->defaultFor($this->unit->id, 'cash')->id;
    $bankBoxId = app(CashBoxService::class)->defaultFor($this->unit->id, 'bank')->id;
    $this->actingAs($this->admin)->post(route('admin.ppdb.cashier.pay', $one), ['cash_box_id' => $cashBoxId])->assertSessionHasNoErrors();
    expect($one->fresh()->status)->toBe('paid')
        ->and(CashEntry::query()->where('source_type', 'ppdb_fee')->where('source_id', $one->id)->value('amount'))->toBe(250000);
    $this->actingAs($this->admin)->get(route('admin.ppdb.cashier.receipt', $one))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($this->admin)->post(route('admin.ppdb.cashier.pay', $one), ['cash_box_id' => $cashBoxId])->assertSessionHasErrors('applicant');
    $this->actingAs($this->admin)->post(route('admin.ppdb.cashier.cancel', $one), ['reason' => 'Salah input'])->assertSessionHasNoErrors();
    expect($one->fresh()->status)->toBe('registered')
        ->and(CashEntry::query()->whereNotNull('reverses_entry_id')->count())->toBe(1);
    $this->actingAs($this->admin)->post(route('admin.ppdb.cashier.pay', $one), ['cash_box_id' => $bankBoxId])->assertSessionHasNoErrors();

    // Seleksi: kuota 1, lulus kedua ditolak. ADR-060: lulus langsung diumumkan, uang pangkal wajib diatur dulu.
    app(PpdbEntranceBillService::class)->configureFee($wave, 1000000, $this->admin);
    $this->actingAs($this->admin)->put(route('admin.ppdb.selection.score', $one), ['academic_score' => 80, 'interview_score' => 90, 'decision' => 'passed'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->put(route('admin.ppdb.selection.score', $two), ['academic_score' => 85, 'interview_score' => 90, 'decision' => 'passed'])->assertSessionHasErrors('decision');
    expect($one->fresh()->average())->toBe(85.0);
    $this->actingAs($this->admin)->put(route('admin.ppdb.selection.score', $two), ['academic_score' => 85, 'interview_score' => 90, 'decision' => 'failed'])->assertSessionHasNoErrors();

    $portal = app(PpdbPortalService::class);
    $portal->createApplicantAccount($one->fresh(), $this->admin);
    expect($one->fresh()->user_id)->not->toBeNull();
    app(PpdbEntranceBillService::class)->configureFee($wave, 2000000, $this->admin);
    $portal->announceWave($wave->fresh(), false, null, $this->admin);
    $this->actingAs($this->admin)->post(route('admin.ppdb.selection.convert'), ['applicant_ids' => [$one->id]])->assertSessionHasErrors('applicant_ids');
    $bill = $one->entranceBill()->firstOrFail();
    app(PpdbEntrancePaymentService::class)->payCash($bill, $cashBoxId, $this->admin);

    $classroom = Classroom::factory()->for($this->unit)->for($this->year)->create(['name' => '1-A']);
    $this->actingAs($this->admin)->post(route('admin.ppdb.selection.convert'), ['applicant_ids' => [$one->id], 'classroom_id' => $classroom->id])->assertSessionHasNoErrors();

    $student = Student::query()->where('nis', 'MI-0001')->sole();
    expect($student->name)->toBe('Calon Satu')->and($student->father_name)->toBe('Ayah Satu')
        ->and($one->fresh()->status)->toBe('converted')->and($one->fresh()->student_id)->toBe($student->id)
        ->and(Enrollment::query()->where('student_id', $student->id)->value('classroom_id'))->toBe($classroom->id)
        ->and(Guardian::query()->where('phone', '081234500001')->sole()->students()->pluck('students.id')->all())->toBe([$student->id]);

    // Data yang sudah jadi siswa terkunci.
    $this->actingAs($this->admin)->post(route('admin.ppdb.cashier.cancel', $one), ['reason' => 'Coba batal'])->assertSessionHasErrors('reason');

    $this->actingAs($this->admin)->get(route('admin.ppdb.report'))
        ->assertInertia(fn (Assert $page) => $page->component('admin/ppdb/report')
            ->where('summary.registered', 2)->where('summary.converted', 1)->where('summary.fee_total', 250000));
    $this->actingAs($this->admin)->get(route('admin.ppdb.report', ['export' => 'excel']))->assertOk()->assertDownload('laporan-ppdb.xlsx');
});

test('halaman PPDB terbuka untuk admin dan tertutup untuk guru', function (): void {
    PpdbWave::query()->create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'name' => 'G1', 'quota' => 10, 'form_fee' => 0, 'is_active' => true]);
    foreach (['admin.ppdb.waves.index', 'admin.ppdb.applicants.index', 'admin.ppdb.selection.index', 'admin.ppdb.cashier.index'] as $name) {
        $this->actingAs($this->admin)->get(route($name))->assertOk();
    }
    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $this->actingAs($teacher)->get(route('admin.ppdb.applicants.index'))->assertForbidden();
});

test('gelombang gratis langsung lunas administrasi', function (): void {
    $wave = PpdbWave::query()->create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'name' => 'G1', 'quota' => 10, 'form_fee' => 0, 'is_active' => true]);
    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.store'), ppdbApplicantPayload($wave->id, ['registration_number' => 'psb-77']))->assertSessionHasNoErrors();
    $a = PpdbApplicant::query()->sole();
    expect($a->status)->toBe('paid')->and($a->registration_number)->toBe('PSB-77');
});
