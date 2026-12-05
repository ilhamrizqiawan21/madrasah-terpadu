<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Audit alur PPDB pemilik (ADR-053/054) dari awal sampai akhir lewat rute HTTP yang dipakai aplikasi:
 * daftar online → bayar formulir → pilih sesi → seleksi/wawancara → pengumuman → uang pangkal
 * (sekali bayar, tenggat 1 bulan) → isian & unggah persyaratan → verifikasi → konversi dengan rombel.
 * Di setiap tahap, tahap berikutnya harus masih terkunci.
 */
beforeEach(function (): void {
    Storage::fake('local');
    Notification::fake();
    Carbon::setTestNow('2026-12-10 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->unit = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Contoh']);
    $this->year = AcademicYear::factory()->create(['name' => '2027/2028', 'starts_on' => '2027-07-01', 'ends_on' => '2027-12-19']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);
});

afterEach(fn () => Carbon::setTestNow());

test('alur PPDB bertahap berjalan runtut dari pendaftaran sampai menjadi siswa', function (): void {
    $admin = $this->admin;

    // 1. Panitia menyiapkan gelombang: alur bertahap, batas pilih sesi, usia, uang pangkal, sesi, persyaratan.
    $this->actingAs($admin)->post(route('admin.ppdb.waves.store'), [
        'unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'name' => 'Gelombang 1', 'quota' => 30,
        'form_fee' => 150000, 'opens_on' => '2026-12-01', 'closes_on' => '2027-03-31', 'is_active' => '1', 'min_age_years' => 6,
    ])->assertSessionHasNoErrors();
    $wave = PpdbWave::query()->sole();
    $this->actingAs($admin)->put(route('admin.ppdb.waves.flow.update', $wave), ['flow' => 'staged', 'selection_booking_deadline' => '2027-01-05 23:59'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->put(route('admin.ppdb.waves.entrance-fee.update', $wave), ['components' => ['L' => [['name' => 'Uang pangkal', 'amount' => 2500000]], 'P' => [['name' => 'Uang pangkal', 'amount' => 2500000]]]])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('admin.ppdb.waves.sessions.store', $wave), ['starts_at' => '2026-12-17 08:00', 'ends_at' => '2026-12-17 11:00', 'capacity' => 10, 'is_active' => true])->assertSessionHasNoErrors();
    $this->actingAs($admin)->put(route('admin.ppdb.waves.requirements.update', $wave), ['items' => [
        ['key' => 'nik', 'label' => 'NIK calon siswa', 'type' => 'text', 'is_required' => true, 'help_text' => null],
        ['key' => 'kartu_keluarga', 'label' => 'Kartu Keluarga', 'type' => 'file', 'is_required' => true, 'help_text' => null],
    ]])->assertSessionHasNoErrors();
    $session = $wave->selectionSessions()->sole();

    // 2. Pendaftaran online: usia di bawah batas ditolak; yang memenuhi mendapat akun calon siswa dan wali, tanpa unggah berkas.
    $payload = ['ppdb_wave_id' => $wave->id, 'name' => 'Calon Runtut', 'gender' => 'L', 'birth_place' => 'Kolaka', 'birth_date' => '2020-03-15',
        'address' => 'Jl. Pemuda 1', 'father_name' => 'Ayah Runtut', 'mother_name' => 'Ibu Runtut', 'parent_phone' => '081277700001',
        'guardian_type' => 'father', 'consent' => '1'];
    $this->post(route('site.ppdb.store'), [...$payload, 'birth_date' => '2022-01-01'])->assertSessionHasErrors('birth_date');
    $this->post(route('site.ppdb.store'), $payload)->assertSessionHasNoErrors();
    $applicant = PpdbApplicant::query()->sole();
    $student = $applicant->user()->firstOrFail();
    $guardian = User::query()->where('username', '081277700001')->sole();
    expect($applicant->status)->toBe(PpdbApplicant::REGISTERED)->and($student->hasRole(RoleEnum::Student->value))->toBeTrue();

    // Belum bayar formulir: tidak bisa pilih sesi; berkas & pengumuman terkunci; wali melihat tagihan formulir.
    $this->actingAs($student)->post(route('student.portal.session.book'), ['date' => '2026-12-17', 'time' => '08:00'])->assertSessionHasErrors('session');
    $this->actingAs($student)->get(route('student.home'))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('applicant.access.documents', false)->where('applicant.access.announcements', false));
    $this->actingAs($guardian)->get(route('guardian.billing'))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('ppdb.0.bills.0.key', 'form')->where('ppdb.0.bills.0.paid', false));

    // 3. Bayar formulir di kasir.
    $cashBox = app(CashBoxService::class)->defaultFor($this->unit->id, 'cash')->id;
    $this->actingAs($admin)->post(route('admin.ppdb.cashier.pay', $applicant), ['cash_box_id' => $cashBox])->assertSessionHasNoErrors();

    // 4. Pilih sesi pada hari terakhir jendela.
    $this->actingAs($student)->post(route('student.portal.session.book'), ['date' => '2026-12-17', 'time' => '08:00'])->assertSessionHasNoErrors();
    expect($applicant->fresh()->selection_session_id)->toBe($session->id);

    // Kehadiran belum bisa dicatat sebelum sesi dimulai; pengumuman ditolak selama masih ada yang belum dinilai.
    $this->actingAs($admin)->post(route('admin.ppdb.applicants.attendance.record', $applicant), ['attendance' => 'present'])->assertSessionHasErrors();

    // 5. Seleksi & wawancara: hari sesi tiba, panitia mencatat hadir lalu menilai.
    Carbon::setTestNow('2026-12-17 09:00:00');
    $this->actingAs($admin)->post(route('admin.ppdb.applicants.attendance.record', $applicant), ['attendance' => 'present'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('admin.ppdb.waves.announce', $wave), [])->assertSessionHasErrors();
    $this->actingAs($admin)->put(route('admin.ppdb.selection.score', $applicant), ['academic_score' => 85, 'interview_score' => 90, 'decision' => 'passed'])->assertSessionHasNoErrors();

    // Sebelum pengumuman: belum ada tagihan uang pangkal, persyaratan masih terkunci.
    expect($applicant->fresh()->entranceBill)->toBeNull();
    $this->actingAs($student)->post(route('student.portal.requirements.answers'), ['answers' => ['nik' => '7401010101010001']])->assertSessionHasErrors();

    // 6. Pengumuman serentak → tagihan uang pangkal terbit dengan tenggat 1 bulan.
    Carbon::setTestNow('2027-01-15 10:00:00');
    $this->actingAs($admin)->post(route('admin.ppdb.waves.announce', $wave), [])->assertSessionHasNoErrors();
    $bill = $applicant->fresh()->entranceBill;
    expect($bill->amount)->toBe(2500000)->and($bill->due_at->setTimezone('Asia/Makassar')->toDateString())->toBe('2027-02-15');
    $this->actingAs($student)->get(route('student.home'))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('applicant.access.announcements', true)->where('applicant.access.documents', false));
    $this->actingAs($guardian)->get(route('guardian.billing'))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('ppdb.0.bills.1.key', 'entrance')->where('ppdb.0.bills.1.paid', false));

    // Konversi ditolak sebelum uang pangkal lunas & persyaratan lengkap.
    $classroom = Classroom::factory()->create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id]);
    $this->actingAs($admin)->post(route('admin.ppdb.selection.convert'), ['applicant_ids' => [$applicant->id], 'classroom_id' => $classroom->id])->assertSessionHasErrors();

    // 7. Uang pangkal lunas sekali bayar → tahap persyaratan terbuka.
    $this->actingAs($admin)->post(route('admin.ppdb.entrance.pay', $bill), ['cash_box_id' => $cashBox])->assertSessionHasNoErrors();
    $this->actingAs($student)->get(route('student.home'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('applicant.access.documents', true));

    // 8. Calon siswa mengisi data dan mengunggah berkas.
    $this->actingAs($student)->post(route('student.portal.requirements.answers'), ['answers' => ['nik' => '7401010101010001']])->assertSessionHasNoErrors();
    $this->actingAs($student)->post(route('student.portal.documents.upload'), [
        'requirement' => 'kartu_keluarga', 'document' => UploadedFile::fake()->create('kk.pdf', 100, 'application/pdf'),
    ])->assertSessionHasNoErrors();

    // Berkas belum diverifikasi → konversi masih ditolak.
    $this->actingAs($admin)->post(route('admin.ppdb.selection.convert'), ['applicant_ids' => [$applicant->id], 'classroom_id' => $classroom->id])->assertSessionHasErrors();

    // 9. Panitia memverifikasi berkas, lalu konversi wajib memilih rombel tahun ajaran gelombang.
    $document = $applicant->fresh()->documents()->sole();
    $this->actingAs($admin)->post(route('admin.ppdb.documents.review', $document), ['status' => 'accepted'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('admin.ppdb.selection.convert'), ['applicant_ids' => [$applicant->id]])->assertSessionHasErrors('classroom_id');
    $this->actingAs($admin)->post(route('admin.ppdb.selection.convert'), ['applicant_ids' => [$applicant->id], 'classroom_id' => $classroom->id])->assertSessionHasNoErrors();

    $converted = $applicant->fresh();
    expect($converted->status)->toBe(PpdbApplicant::CONVERTED)
        ->and(Student::query()->whereKey($converted->student_id)->exists())->toBeTrue()
        ->and(Student::query()->findOrFail($converted->student_id)->enrollments()->where('classroom_id', $classroom->id)->exists())->toBeTrue();
});
