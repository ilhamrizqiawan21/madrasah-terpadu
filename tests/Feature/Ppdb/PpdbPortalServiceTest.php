<?php

declare(strict_types=1);

use App\Enums\GuardianRelation;
use App\Enums\Permission;
use App\Enums\PpdbDocumentStatus;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Guardian;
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
    $otherHead->assignRole(RoleEnum::UnitHead->value);
    $otherHead->givePermissionTo(Permission::StudentsManage->value);
    StaffProfile::query()->create(['user_id' => $otherHead->id, 'unit_id' => $this->otherUnit->id]);

    expect(fn () => $portal->reviewDocument($doc, PpdbDocumentStatus::Accepted, null, $otherHead))
        ->toThrow(AuthorizationException::class);

    $applicant->forceFill(['status' => PpdbApplicant::CONVERTED])->save();
    expect(fn () => $portal->reviewDocument($doc->fresh(), PpdbDocumentStatus::Accepted, null, $admin))
        ->toThrow(ValidationException::class);
});

test('wali dengan nomor HP yang cocok dapat mengunggah berkas meski format belum ternormalisasi, dan wali lain ditolak', function (): void {
    $applicant = registerPortalApplicant();
    $guardian = Guardian::query()->where('phone', '081234567890')->sole();
    $guardian->forceFill(['phone' => '6281234567890'])->save();
    $guardianUser = User::query()->findOrFail($guardian->user_id);

    $mismatchUser = User::factory()->create();
    $mismatchUser->assignRole(RoleEnum::Guardian->value);
    Guardian::query()->create([
        'user_id' => $mismatchUser->id,
        'name' => 'Wali Lain',
        'phone' => '081200009999',
        'relation' => GuardianRelation::Father,
    ]);

    $portal = app(PpdbPortalService::class);
    $doc = $portal->uploadDocument($applicant, 'Kartu Keluarga', UploadedFile::fake()->create('kk.pdf', 100, 'application/pdf'), $guardianUser);

    expect($doc->status)->toBe(PpdbDocumentStatus::Pending);

    expect(fn () => $portal->uploadDocument($applicant, 'Akta Kelahiran', UploadedFile::fake()->create('akta.pdf', 100, 'application/pdf'), $mismatchUser))
        ->toThrow(ModelNotFoundException::class);
});

test('unggah berkas menolak format dan ukuran tidak valid serta batas maksimal 10 berkas', function (): void {
    $slots = collect(range(1, 10))->map(fn (int $i): string => "Syarat {$i}")->implode("\n");
    $this->wave->update(['requirements' => $slots]);

    $applicant = registerPortalApplicant();
    $studentUser = User::query()->findOrFail($applicant->user_id);
    $portal = app(PpdbPortalService::class);

    expect(fn () => $portal->uploadDocument($applicant, 'Syarat 1', UploadedFile::fake()->create('catatan.txt', 10, 'text/plain'), $studentUser))
        ->toThrow(ValidationException::class);

    expect(fn () => $portal->uploadDocument($applicant, 'Syarat 1', UploadedFile::fake()->create('terlalu-besar.pdf', 5121, 'application/pdf'), $studentUser))
        ->toThrow(ValidationException::class);

    foreach (range(1, 10) as $i) {
        $portal->uploadDocument($applicant, "Syarat {$i}", UploadedFile::fake()->create("syarat-{$i}.pdf", 50, 'application/pdf'), $studentUser);
    }

    // Simulasikan ada syarat ke-11 pada gelombang dan pastikan batas 10 berkas tetap ditegakkan.
    $this->wave->update(['requirements' => $slots."\nSyarat 11"]);
    // RequirementSlots() membatasi 10 slot; uji langsung batas 10 dokumen bila slot berbeda sudah terisi 10 baris.
    PpdbApplicantDocument::query()->where('ppdb_applicant_id', $applicant->id)->where('requirement', 'Syarat 10')->update(['requirement' => 'Slot Tambahan']);

    expect(fn () => $portal->uploadDocument($applicant->fresh(), 'Syarat 10', UploadedFile::fake()->create('ke-11.pdf', 50, 'application/pdf'), $studentUser))
        ->toThrow(ValidationException::class);
});
