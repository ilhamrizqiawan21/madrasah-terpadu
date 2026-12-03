<?php

declare(strict_types=1);

use App\Enums\PpdbDocumentStatus;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\PpdbApplicant;
use App\Models\PpdbApplicantDocument;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\Ppdb\PpdbService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Storage::fake('local');
    Carbon::setTestNow('2026-12-10 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->unit = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqomah']);
    $this->otherUnit = Unit::factory()->create(['code' => 'RA', 'name' => 'RA Darul Istiqomah']);
    $this->year = AcademicYear::factory()->active()->create(['name' => '2027/2028']);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id,
        'academic_year_id' => $this->year->id,
        'name' => 'Gelombang 1',
        'quota' => 10,
        'form_fee' => 0,
        'requirements' => "Kartu Keluarga*\nAkta Kelahiran",
        'opens_on' => '2026-12-01',
        'closes_on' => '2027-01-31',
        'verification_deadline' => '2027-01-15',
        'is_active' => true,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

function registerPortalApplicant(array $extra = []): PpdbApplicant
{
    $result = app(PpdbService::class)->registerOnline([
        'ppdb_wave_id' => test()->wave->id,
        'name' => 'Ahmad Fauzan',
        'gender' => 'L',
        'birth_place' => 'Kolaka',
        'birth_date' => '2020-03-15',
        'address' => 'Jl. Pemuda 1',
        'father_name' => 'Ayah Fauzan',
        'mother_name' => 'Ibu Fauzan',
        'parent_phone' => '081234567890',
        'guardian_type' => 'father',
        ...$extra,
    ], null, []);

    return $result['applicant'];
}

test('pendaftar dapat mengunggah dan mengganti berkas yang belum diterima, berkas lama terhapus dari disk, dan audit tercatat', function (): void {
    $applicant = registerPortalApplicant();
    $studentUser = User::query()->findOrFail($applicant->user_id);
    $portal = app(PpdbPortalService::class);

    $first = UploadedFile::fake()->create('kk-lama.pdf', 100, 'application/pdf');
    $doc = $portal->uploadDocument($applicant, 'Kartu Keluarga', $first, $studentUser);

    expect($doc->status)->toBe(PpdbDocumentStatus::Pending)
        ->and($doc->requirement)->toBe('Kartu Keluarga')
        ->and(Storage::disk('local')->exists($doc->path))->toBeTrue();

    $oldPath = $doc->path;

    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    $portal->reviewDocument($doc, PpdbDocumentStatus::Revision, 'Foto buram, silakan unggah ulang.', $admin);

    $second = UploadedFile::fake()->create('kk-baru.pdf', 120, 'application/pdf');
    $updated = $portal->uploadDocument($applicant, 'Kartu Keluarga', $second, $studentUser);

    expect($updated->id)->toBe($doc->id)
        ->and($updated->status)->toBe(PpdbDocumentStatus::Pending)
        ->and($updated->review_note)->toBeNull()
        ->and($updated->reviewed_by)->toBeNull()
        ->and($updated->reviewed_at)->toBeNull()
        ->and($updated->path)->not->toBe($oldPath)
        ->and(Storage::disk('local')->exists($oldPath))->toBeFalse()
        ->and(Storage::disk('local')->exists($updated->path))->toBeTrue();

    expect(AuditLog::query()->where('action', 'ppdb.document_uploaded')->count())->toBe(2);
});

test('mengganti berkas yang sudah diterima ditolak', function (): void {
    $applicant = registerPortalApplicant();
    $studentUser = User::query()->findOrFail($applicant->user_id);
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    $portal = app(PpdbPortalService::class);
    $doc = $portal->uploadDocument($applicant, 'Kartu Keluarga', UploadedFile::fake()->create('kk.pdf', 100, 'application/pdf'), $studentUser);
    $portal->reviewDocument($doc, PpdbDocumentStatus::Accepted, null, $admin);

    expect(fn () => $portal->uploadDocument($applicant, 'Kartu Keluarga', UploadedFile::fake()->create('kk-2.pdf', 100, 'application/pdf'), $studentUser))
        ->toThrow(ValidationException::class);

    expect(Storage::disk('local')->exists($doc->fresh()->path))->toBeTrue();
});

test('unggah berkas setelah batas waktu verifikasi ditolak untuk pendaftar dan wali', function (): void {
    $applicant = registerPortalApplicant();
    $studentUser = User::query()->findOrFail($applicant->user_id);
    $guardianUser = User::query()->where('username', '081234567890')->sole();
    $portal = app(PpdbPortalService::class);

    Carbon::setTestNow('2027-01-16 08:00:00');

    expect(fn () => $portal->uploadDocument($applicant, 'Kartu Keluarga', UploadedFile::fake()->create('kk.pdf', 100, 'application/pdf'), $studentUser))
        ->toThrow(ValidationException::class);

    expect(fn () => $portal->uploadDocument($applicant, 'Kartu Keluarga', UploadedFile::fake()->create('kk.pdf', 100, 'application/pdf'), $guardianUser))
        ->toThrow(ValidationException::class);
});

test('pendaftar lain dan wali lain ditolak saat mencoba mengunggah berkas (IDOR)', function (): void {
    $applicant = registerPortalApplicant();
    $otherApplicant = registerPortalApplicant([
        'name' => 'Budi Santoso',
        'birth_date' => '2020-04-10',
        'parent_phone' => '081299998888',
    ]);

    $otherStudentUser = User::query()->findOrFail($otherApplicant->user_id);
    $otherGuardianUser = User::query()->where('username', '081299998888')->sole();
    $portal = app(PpdbPortalService::class);

    expect(fn () => $portal->uploadDocument($applicant, 'Kartu Keluarga', UploadedFile::fake()->create('kk.pdf', 100, 'application/pdf'), $otherStudentUser))
        ->toThrow(ModelNotFoundException::class);

    expect(fn () => $portal->uploadDocument($applicant, 'Kartu Keluarga', UploadedFile::fake()->create('kk.pdf', 100, 'application/pdf'), $otherGuardianUser))
        ->toThrow(ModelNotFoundException::class);
});

test('panitia wajib mengisi alasan saat meminta perbaikan dan dibatasi cakupan unit serta izin', function (): void {
    $applicant = registerPortalApplicant();
    $studentUser = User::query()->findOrFail($applicant->user_id);
    $portal = app(PpdbPortalService::class);
    $doc = $portal->uploadDocument($applicant, 'Kartu Keluarga', UploadedFile::fake()->create('kk.pdf', 100, 'application/pdf'), $studentUser);

    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    expect(fn () => $portal->reviewDocument($doc, PpdbDocumentStatus::Revision, '   ', $admin))
        ->toThrow(ValidationException::class);

    $reviewed = $portal->reviewDocument($doc, PpdbDocumentStatus::Revision, 'Berkas terpotong.', $admin);
    expect($reviewed->status)->toBe(PpdbDocumentStatus::Revision)
        ->and($reviewed->review_note)->toBe('Berkas terpotong.')
        ->and($reviewed->reviewed_by)->toBe($admin->id)
        ->and(AuditLog::query()->where('action', 'ppdb.document_revision')->exists())->toBeTrue();

    $otherHead = User::factory()->create();
    $otherHead->assignRole(RoleEnum::Headmaster->value);
    $otherHead->givePermissionTo('ppdb.manage');
    StaffProfile::query()->create(['user_id' => $otherHead->id, 'unit_id' => $this->otherUnit->id]);

    expect(fn () => $portal->reviewDocument($doc, PpdbDocumentStatus::Accepted, null, $otherHead))
        ->toThrow(AuthorizationException::class);
});
