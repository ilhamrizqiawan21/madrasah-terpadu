<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Enums\StudentCardKind;
use App\Models\Student;
use App\Models\StudentCard;
use App\Models\Unit;
use App\Models\User;
use App\Services\Attendance\GateScanService;
use App\Services\Attendance\StudentCardService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\UniqueConstraintViolationException;

/*
 * ADR-071 butir 1 (T-2437): UID RFID hanya terkunci selama kartunya aktif.
 */

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function reRegisterAdmin(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole(RoleEnum::Admin->value);

    return $user;
}

function reRegisterUnit(): Unit
{
    return Unit::factory()->create([
        'attendance_settings' => [
            'check_in_opens_at' => '05:30',
            'late_after' => '07:00',
            'absent_after' => '09:00',
            'check_out_opens_at' => '11:00',
        ],
    ]);
}

test('kartu RFID yang dicabut bisa didaftarkan ulang ke siswa yang sama, riwayat lama tetap ada', function (): void {
    $admin = reRegisterAdmin();
    $student = Student::factory()->create();

    $this->actingAs($admin)->from(route('admin.student-cards.index'))
        ->post(route('admin.students.cards.rfid.register', $student), ['uid' => '04:A1:B2:C3'])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)->from(route('admin.student-cards.index'))
        ->delete(route('admin.students.cards.revoke', $student), ['kind' => 'rfid'])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)->from(route('admin.student-cards.index'))
        ->post(route('admin.students.cards.rfid.register', $student), ['uid' => '04A1B2C3'])
        ->assertRedirect(route('admin.student-cards.index'))
        ->assertSessionHasNoErrors();

    $cards = StudentCard::query()->where('student_id', $student->id)->orderBy('id')->get();

    expect($cards)->toHaveCount(2)
        ->and($cards[0]->revoked_at)->not->toBeNull()
        ->and($cards[1]->revoked_at)->toBeNull()
        ->and($cards[0]->token_hash)->toBe($cards[1]->token_hash)
        ->and(app(StudentCardService::class)->findActiveByRawToken('04:A1:B2:C3')?->id)->toBe($cards[1]->id);
});

test('kartu RFID yang dicabut bisa dipakai siswa lain dan langsung diterima di gerbang', function (): void {
    $admin = reRegisterAdmin();
    $unit = reRegisterUnit();
    $first = Student::factory()->create(['unit_id' => $unit->id]);
    $second = Student::factory()->create(['unit_id' => $unit->id]);
    $service = app(StudentCardService::class);

    $service->registerRfid($first, '04A1B2C3', $admin);
    $service->revokeActive($first, $admin, StudentCardKind::Rfid);

    $this->actingAs($admin)->from(route('admin.student-cards.index'))
        ->post(route('admin.students.cards.rfid.register', $second), ['uid' => '04A1B2C3'])
        ->assertSessionHasNoErrors();

    $at = CarbonImmutable::parse('2026-12-08 06:30', 'Asia/Makassar');
    $outcome = app(GateScanService::class)->scan('04:A1:B2:C3', $admin, at: $at);

    expect($outcome->accepted)->toBeTrue()
        ->and($outcome->student?->id)->toBe($second->id)
        ->and($first->activeCards()->count())->toBe(0);
});

test('UID yang masih aktif tetap ditolak dengan nama pemegangnya, dan pada siswa yang sama dengan pesan sendiri', function (): void {
    $admin = reRegisterAdmin();
    $owner = Student::factory()->create(['name' => 'Ahmad Fauzi']);
    $other = Student::factory()->create();
    app(StudentCardService::class)->registerRfid($owner, '04A1B2C3', $admin);

    $this->actingAs($admin)->from(route('admin.student-cards.index'))
        ->post(route('admin.students.cards.rfid.register', $other), ['uid' => '04A1B2C3'])
        ->assertSessionHasErrors(['uid' => "UID kartu RFID masih aktif pada kartu Ahmad Fauzi ({$owner->nis}). Cabut dulu kartu itu di Absensi › Kartu Siswa."]);

    $this->actingAs($admin)->from(route('admin.student-cards.index'))
        ->post(route('admin.students.cards.rfid.register', $owner), ['uid' => '04A1B2C3'])
        ->assertSessionHasErrors(['uid' => 'Kartu RFID ini sudah aktif untuk Ahmad Fauzi.']);

    expect(StudentCard::query()->count())->toBe(1)
        ->and($owner->activeCards()->count())->toBe(1);
});

test('UID yang masih aktif pada siswa terhapus tetap ditolak', function (): void {
    $admin = reRegisterAdmin();
    $deleted = Student::factory()->create();
    $other = Student::factory()->create();
    app(StudentCardService::class)->registerRfid($deleted, '04A1B2C3', $admin);
    $deleted->delete();

    expect(fn () => app(StudentCardService::class)->registerRfid($other, '04A1B2C3', $admin))
        ->toThrow(DomainException::class, 'UID kartu RFID masih aktif pada siswa yang sudah dihapus. Hubungi admin untuk mencabutnya.');
});

test('basis data menolak dua kartu aktif dengan UID sama, tetapi membolehkan banyak kartu dicabut', function (): void {
    $first = Student::factory()->create();
    $second = Student::factory()->create();
    $hash = StudentCardService::hashToken('04A1B2C3');
    $row = fn (Student $s, $revokedAt) => [
        'student_id' => $s->id,
        'kind' => StudentCardKind::Rfid,
        'token_hash' => $hash,
        'issued_at' => now(),
        'revoked_at' => $revokedAt,
    ];

    StudentCard::query()->create($row($first, now()));
    StudentCard::query()->create($row($second, now()));
    StudentCard::query()->create($row($first, null));

    expect(fn () => StudentCard::query()->create($row($second, null)))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('gerbang menawarkan hubungkan untuk kartu RFID yang sudah dicabut', function (): void {
    $admin = reRegisterAdmin();
    $officer = User::factory()->create(['is_active' => true]);
    $officer->assignRole(RoleEnum::GateOfficer->value);
    $first = Student::factory()->create();
    $second = Student::factory()->create();
    $service = app(StudentCardService::class);
    $qr = $service->issueQr($first, $admin);
    $service->registerRfid($first, '04A1B2C3', $admin);
    $service->revokeActive($first, $admin);

    $this->actingAs($officer)
        ->postJson(route('gate.scan'), ['token' => '04:A1:B2:C3'])
        ->assertOk()
        ->assertJsonPath('code', 'revoked_card')
        ->assertJsonPath('linkable_uid', null);

    $this->actingAs($admin)
        ->postJson(route('gate.scan'), ['token' => '04:A1:B2:C3'])
        ->assertOk()
        ->assertJsonPath('code', 'revoked_card')
        ->assertJsonPath('linkable_uid', '04A1B2C3');

    // Token QR yang dicabut tidak ditawarkan sebagai RFID.
    $this->actingAs($admin)
        ->postJson(route('gate.scan'), ['token' => $qr['token']])
        ->assertJsonPath('code', 'revoked_card')
        ->assertJsonPath('linkable_uid', null);

    $this->actingAs($admin)
        ->postJson(route('gate.cards.link'), ['student_id' => $second->id, 'uid' => '04A1B2C3'])
        ->assertOk();

    expect($service->findActiveByRawToken('04A1B2C3')?->student_id)->toBe($second->id);
});
