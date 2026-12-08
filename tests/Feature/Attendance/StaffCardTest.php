<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Enums\StudentCardKind;
use App\Models\AuditLog;
use App\Models\StaffCard;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\User;
use App\Services\Attendance\StaffCardService;
use App\Services\Attendance\StudentCardService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function createStaffUser(string $name = 'Guru Uji', ?string $nip = '19900101'): User
{
    $user = User::factory()->create(['name' => $name, 'is_active' => true]);
    $user->assignRole(RoleEnum::Teacher->value);

    if ($nip !== null) {
        StaffProfile::query()->create([
            'user_id' => $user->id,
            'nip' => $nip,
            'position' => 'Guru',
        ]);
    }

    return $user;
}

test('kartu RFID pegawai dapat didaftarkan, dinormalisasi, disembunyikan hash-nya, dicabut, dan didaftarkan ulang', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(RoleEnum::Admin->value);
    $staffA = createStaffUser('Ustadz Ahmad', 'NIP-001');
    $staffB = createStaffUser('Ustadzah Siti', 'NIP-002');
    $service = app(StaffCardService::class);

    $card1 = $service->register($staffA, '04:a1:b2:c3', $admin);

    expect($card1->user_id)->toBe($staffA->id)
        ->and($card1->token_hash)->toBe(StudentCardService::hashToken('04A1B2C3'))
        ->and($card1->revoked_at)->toBeNull()
        ->and($card1->issued_by)->toBe($admin->id)
        ->and($card1->toArray())->not->toHaveKey('token_hash')
        ->and($card1->toArray())->not->toHaveKey('active_token_hash')
        ->and($service->findActiveByRawUid('04-A1-B2-C3')?->id)->toBe($card1->id)
        ->and($service->findRevokedByRawUid('04:A1:B2:C3'))->toBeNull()
        ->and(AuditLog::query()->where('action', 'staff_card_issued')->where('subject_id', $staffA->id)->exists())->toBeTrue();

    // Cabut kartu lalu cari lewat findRevokedByRawUid.
    $revokedCount = $service->revoke($staffA, $admin);
    expect($revokedCount)->toBe(1)
        ->and($service->findActiveByRawUid('04A1B2C3'))->toBeNull()
        ->and($service->findRevokedByRawUid('04:a1:b2:c3')?->id)->toBe($card1->id)
        ->and(AuditLog::query()->where('action', 'staff_card_revoked')->where('subject_id', $staffA->id)->exists())->toBeTrue();

    // Daftar ulang UID yang sama ke pegawai lain; riwayat lama tetap tersimpan.
    $card2 = $service->register($staffB, '04A1B2C3', $admin);

    expect($card2->id)->not->toBe($card1->id)
        ->and($card2->user_id)->toBe($staffB->id)
        ->and($service->findActiveByRawUid('04:A1:B2:C3')?->id)->toBe($card2->id)
        ->and(StaffCard::query()->count())->toBe(2)
        ->and($card1->fresh()?->revoked_at)->not->toBeNull();
});

test('mendaftarkan UID baru untuk pegawai yang sama otomatis mencabut kartu aktif sebelumnya', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $staff = createStaffUser('Ustadz Hasan');
    $service = app(StaffCardService::class);

    $oldCard = $service->register($staff, '11223344', $admin);
    $newCard = $service->register($staff, '55667788', $admin);

    expect($oldCard->fresh()?->revoked_at)->not->toBeNull()
        ->and($newCard->fresh()?->revoked_at)->toBeNull()
        ->and(StaffCard::query()->where('user_id', $staff->id)->active()->count())->toBe(1);
});

test('UID RFID yang masih aktif pada pegawai lain atau pegawai sama ditolak dengan pesan pemegang', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $owner = createStaffUser('Pak Rahmat', '19880202');
    $other = createStaffUser('Bu Aminah', '19910303');
    $service = app(StaffCardService::class);

    $service->register($owner, 'AA:BB:CC:DD', $admin);

    expect(fn () => $service->register($owner, 'AABBCCDD', $admin))
        ->toThrow(DomainException::class, 'Kartu RFID ini sudah aktif untuk Pak Rahmat.');

    expect(fn () => $service->register($other, 'AABBCCDD', $admin))
        ->toThrow(DomainException::class, 'Pak Rahmat');
});

test('cek silang: UID yang masih aktif di kartu siswa (termasuk siswa terhapus) ditolak dengan pesan pemegangnya', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $staff = createStaffUser('Ustadzah Nur');
    $student = Student::factory()->create(['name' => 'Zaki Pratama', 'nis' => 'MI-9988']);
    $deletedStudent = Student::factory()->create(['name' => 'Siswa Terhapus', 'nis' => 'MI-9989']);

    $studentCards = app(StudentCardService::class);
    $staffCards = app(StaffCardService::class);

    $studentCards->registerRfid($student, 'DE:AD:BE:EF', $admin);
    $studentCards->registerRfid($deletedStudent, 'CA:FE:BA:BE', $admin);
    $deletedStudent->delete();

    expect(fn () => $staffCards->register($staff, 'DEADBEEF', $admin))
        ->toThrow(DomainException::class, 'Zaki Pratama (MI-9988)');

    expect(fn () => $staffCards->register($staff, 'CAFEBABE', $admin))
        ->toThrow(DomainException::class, 'siswa yang sudah dihapus');

    // Jika kartu siswa dicabut, UID tersebut boleh dipakai untuk kartu pegawai.
    $studentCards->revokeActive($student, $admin, StudentCardKind::Rfid);
    $staffCard = $staffCards->register($staff, 'DEADBEEF', $admin);
    expect($staffCard->user_id)->toBe($staff->id);
});

test('basis data menolak dua kartu pegawai aktif dengan UID sama, tetapi membolehkan banyak kartu dicabut', function (): void {
    $staffA = createStaffUser('Pegawai 1', '1001');
    $staffB = createStaffUser('Pegawai 2', '1002');
    $hash = StudentCardService::hashToken('01020304');

    $row = fn (User $u, $revokedAt) => [
        'user_id' => $u->id,
        'token_hash' => $hash,
        'issued_at' => now(),
        'revoked_at' => $revokedAt,
    ];

    StaffCard::query()->create($row($staffA, now()));
    StaffCard::query()->create($row($staffB, now()));
    StaffCard::query()->create($row($staffA, null));

    expect(fn () => StaffCard::query()->create($row($staffB, null)))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('UID RFID tidak valid ditolak', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $staff = createStaffUser('Pegawai Uji');

    expect(fn () => app(StaffCardService::class)->register($staff, '12', $admin))
        ->toThrow(DomainException::class, '4–32 karakter');
});
