<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Enums\PpdbDocumentStatus;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\Ppdb\PpdbService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Storage::fake('local');
    Carbon::setTestNow('2026-12-10 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->unit = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqomah']);
    $this->otherUnit = Unit::factory()->create(['code' => 'RA', 'name' => 'RA Darul Istiqomah']);
    $this->year = AcademicYear::factory()->active()->create(['name' => '2027/2028', 'starts_on' => '2027-07-13']);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id,
        'academic_year_id' => $this->year->id,
        'name' => 'Gelombang 1',
        'quota' => 10,
        'form_fee' => 0,
        'requirements' => "Kartu Keluarga*\nAkta Kelahiran",
        'opens_on' => '2026-12-01',
        'closes_on' => '2027-01-31',
        'verification_deadline' => '2026-12-05',
        'is_active' => true,
    ]);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);
});

afterEach(fn () => Carbon::setTestNow());

function createOfficeApplicant(User $actor, string $name = 'Calon Kantor'): PpdbApplicant
{
    return app(PpdbService::class)->saveApplicant(null, [
        'ppdb_wave_id' => test()->wave->id,
        'name' => $name,
        'gender' => 'L',
        'guardian_type' => 'father',
        'father_name' => 'Ayah Kantor',
        'parent_phone' => '081234560001',
    ], null, $actor);
}

test('panitia tidak dapat membuat pendaftar baru setelah tahun ajaran dimulai', function (): void {
    $this->year->forceFill(['starts_on' => '2026-12-10'])->save();

    expect(fn () => createOfficeApplicant($this->admin))->toThrow(ValidationException::class);
    expect(PpdbApplicant::query()->count())->toBe(0);
});

test('daftar pendaftar menandai dan menyaring kedaluwarsa tanpa menghapus datanya', function (): void {
    $applicant = createOfficeApplicant($this->admin);
    $this->year->forceFill(['starts_on' => '2026-12-10'])->save();

    $this->actingAs($this->admin)
        ->get(route('admin.ppdb.applicants.index', ['expired' => 1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('applicants.data', 1)
            ->where('applicants.data.0.id', $applicant->id)
            ->where('applicants.data.0.expired', true)
            ->where('filters.expired', true));

    expect(PpdbApplicant::query()->whereKey($applicant->id)->exists())->toBeTrue();
});

test('panitia dapat membuat akun untuk pendaftar kantor sekali saja dan ditolak bila dibuat dua kali', function (): void {
    $applicant = createOfficeApplicant($this->admin);
    expect($applicant->user_id)->toBeNull();

    $this->actingAs($this->admin)
        ->post(route('admin.ppdb.applicants.account.create', $applicant))
        ->assertRedirect();

    $applicant->refresh();
    expect($applicant->user_id)->not->toBeNull();

    $this->actingAs($this->admin)
        ->post(route('admin.ppdb.applicants.account.create', $applicant))
        ->assertSessionHasErrors('applicant');
});

test('panitia dibatasi cakupan unit saat verifikasi berkas, unggah atas nama, dan buat akun', function (): void {
    $applicant = createOfficeApplicant($this->admin);
    $doc = app(PpdbPortalService::class)->uploadDocument(
        $applicant,
        'Kartu Keluarga',
        UploadedFile::fake()->create('kk.pdf', 100, 'application/pdf'),
        $this->admin,
    );

    $otherUnitStaff = User::factory()->create();
    $otherUnitStaff->assignRole(RoleEnum::UnitHead->value);
    $otherUnitStaff->givePermissionTo(Permission::StudentsManage->value);
    StaffProfile::query()->create(['user_id' => $otherUnitStaff->id, 'unit_id' => $this->otherUnit->id]);

    $this->actingAs($otherUnitStaff)
        ->post(route('admin.ppdb.documents.review', $doc), ['status' => 'accepted'])
        ->assertForbidden();

    $this->actingAs($otherUnitStaff)
        ->post(route('admin.ppdb.applicants.account.create', $applicant))
        ->assertForbidden();

    $this->actingAs($otherUnitStaff)
        ->post(route('admin.ppdb.applicants.documents.upload', $applicant), [
            'requirement' => 'Akta Kelahiran',
            'document' => UploadedFile::fake()->create('akta.pdf', 100, 'application/pdf'),
        ])
        ->assertForbidden();
});

test('panitia wajib mengisi alasan saat meminta perbaikan dan filter berkas perlu diperiksa bekerja akurat', function (): void {
    $pendingApplicant = createOfficeApplicant($this->admin, 'Butuh Verifikasi');
    $acceptedApplicant = createOfficeApplicant($this->admin, 'Sudah Lengkap');

    $portal = app(PpdbPortalService::class);
    $doc1 = $portal->uploadDocument($pendingApplicant, 'Kartu Keluarga', UploadedFile::fake()->create('kk1.pdf', 100, 'application/pdf'), $this->admin);
    $doc2 = $portal->uploadDocument($acceptedApplicant, 'Kartu Keluarga', UploadedFile::fake()->create('kk2.pdf', 100, 'application/pdf'), $this->admin);
    $portal->reviewDocument($doc2, PpdbDocumentStatus::Accepted, null, $this->admin);

    $this->actingAs($this->admin)
        ->post(route('admin.ppdb.documents.review', $doc1), ['status' => 'revision', 'review_note' => ''])
        ->assertSessionHasErrors('review_note');

    $this->actingAs($this->admin)
        ->post(route('admin.ppdb.documents.review', $doc1), ['status' => 'revision', 'review_note' => 'Foto buram'])
        ->assertRedirect();

    expect($doc1->fresh()->status)->toBe(PpdbDocumentStatus::Revision)
        ->and($doc1->fresh()->review_note)->toBe('Foto buram');

    $this->actingAs($this->admin)
        ->get(route('admin.ppdb.applicants.index', ['unit_id' => $this->unit->id, 'needs_doc_review' => 1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('applicants.data', 1)
            ->where('applicants.data.0.name', 'Butuh Verifikasi'));
});
