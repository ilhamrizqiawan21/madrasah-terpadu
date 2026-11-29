<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Enums\StudentCardKind;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\StudentCard;
use App\Models\User;
use App\Services\Attendance\StudentCardService;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function cardAdmin(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole(RoleEnum::Admin->value);

    return $user;
}

test('tamu dan peran tanpa izin ditolak mengakses kartu siswa', function (): void {
    $student = Student::factory()->create();

    $this->post(route('admin.students.cards.qr.issue', $student))
        ->assertRedirect(route('login'));

    $teacher = User::factory()->create(['is_active' => true]);
    $teacher->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($teacher)
        ->post(route('admin.students.cards.qr.issue', $student))
        ->assertForbidden();

    $this->actingAs($teacher)
        ->post(route('admin.students.cards.rfid.register', $student), ['uid' => 'AB:CD:12:34'])
        ->assertForbidden();

    $this->actingAs($teacher)
        ->delete(route('admin.students.cards.revoke', $student))
        ->assertForbidden();
});

test('menerbitkan kartu QR menyimpan hash SHA-256, token hanya terenkripsi, dan membatasi satu QR aktif', function (): void {
    $admin = cardAdmin();
    $student = Student::factory()->create();
    $service = app(StudentCardService::class);

    $first = $service->issueQr($student, $admin);
    expect(strlen($first['token']))->toBe(64)
        ->and($first['card']->kind)->toBe(StudentCardKind::Qr)
        ->and($first['card']->token_hash)->toBe(hash('sha256', $first['token']))
        ->and($first['card']->token_hash)->not->toBe($first['token'])
        ->and($first['card']->getRawOriginal('token_encrypted'))->not->toContain($first['token'])
        ->and($first['card']->fresh()?->token_encrypted)->toBe($first['token']);

    expect($service->findActiveByRawToken($first['token'])?->id)->toBe($first['card']->id);

    // Ganti QR (kartu hilang) → QR pertama otomatis dicabut, hanya satu QR aktif tersisa.
    $second = $service->issueQr($student, $admin);

    expect(StudentCard::query()->where('student_id', $student->id)->active()->count())->toBe(1)
        ->and($first['card']->fresh()?->isActive())->toBeFalse()
        ->and($service->findActiveByRawToken($first['token']))->toBeNull()
        ->and($service->findActiveByRawToken($second['token'])?->id)->toBe($second['card']->id);

    // Token mentah tidak pernah tercatat di audit log.
    $auditPayloads = AuditLog::query()
        ->where('subject_id', $student->id)
        ->pluck('after')
        ->map(fn ($v): string => json_encode($v) ?: '')
        ->implode(' ');

    expect($auditPayloads)->not->toContain($first['token'])
        ->not->toContain($second['token']);
});

test('kartu RFID menormalisasi UID dan menolak duplikat serta pencabutan menonaktifkan kartu', function (): void {
    $admin = cardAdmin();
    $student1 = Student::factory()->create();
    $student2 = Student::factory()->create();
    $service = app(StudentCardService::class);

    $this->actingAs($admin)
        ->from(route('admin.students.index'))
        ->post(route('admin.students.cards.rfid.register', $student1), [
            'uid' => 'ab:cd-12 34',
        ])
        ->assertRedirect(route('admin.students.index'))
        ->assertSessionHasNoErrors();

    $card = $student1->activeCards()->first();
    expect($card)->not->toBeNull()
        ->and($card?->kind)->toBe(StudentCardKind::Rfid)
        ->and($card?->token_hash)->toBe(hash('sha256', 'ABCD1234'))
        ->and($service->findActiveByRawToken('ab:cd-12 34')?->id)->toBe($card?->id)
        ->and($service->findActiveByRawToken('ABCD1234')?->id)->toBe($card?->id);

    // UID sama pada siswa lain ditolak.
    $this->actingAs($admin)
        ->from(route('admin.students.index'))
        ->post(route('admin.students.cards.rfid.register', $student2), [
            'uid' => 'ABCD1234',
        ])
        ->assertSessionHasErrors('uid');

    // Cabut kartu → tidak lagi ditemukan saat scan.
    $this->actingAs($admin)
        ->from(route('admin.students.index'))
        ->delete(route('admin.students.cards.revoke', $student1))
        ->assertRedirect(route('admin.students.index'));

    expect($student1->activeCards()->first())->toBeNull()
        ->and($service->findActiveByRawToken('ABCD1234'))->toBeNull();
});

test('ADR-038: QR dan RFID aktif bersamaan, cetak ulang memakai QR yang sama, cabut RFID tidak menyentuh QR', function (): void {
    $admin = cardAdmin();
    $student = Student::factory()->create();
    $service = app(StudentCardService::class);

    $first = $service->qrTokenForPrint($student, $admin);
    expect($service->qrTokenForPrint($student, $admin))->toBe($first)
        ->and(StudentCard::query()->where('student_id', $student->id)->count())->toBe(1);

    $service->registerRfid($student, 'AA:BB:CC:DD', $admin);
    expect(StudentCard::query()->where('student_id', $student->id)->active()->count())->toBe(2)
        ->and($service->findActiveByRawToken($first)?->kind)->toBe(StudentCardKind::Qr)
        ->and($service->findActiveByRawToken('AABBCCDD')?->kind)->toBe(StudentCardKind::Rfid);

    // Cetak PDF tidak mengganti QR: token lama tetap berlaku.
    $this->actingAs($admin)->post(route('admin.students.cards.print', $student))->assertOk();
    expect($service->findActiveByRawToken($first))->not->toBeNull();

    // Cabut khusus RFID dari halaman Kartu RFID.
    $this->actingAs($admin)
        ->from(route('admin.students.index'))
        ->delete(route('admin.students.cards.revoke', $student), ['kind' => 'rfid'])
        ->assertRedirect(route('admin.students.index'));

    expect($service->findActiveByRawToken('AABBCCDD'))->toBeNull()
        ->and($service->findActiveByRawToken($first))->not->toBeNull()
        ->and($service->findRevokedByRawToken('AABBCCDD')?->kind)->toBe(StudentCardKind::Rfid);

    // Kartu lama tanpa token tersimpan (terbit sebelum ADR-038) diganti sekali saat dicetak, lalu stabil.
    StudentCard::query()->where('student_id', $student->id)->update(['token_encrypted' => null]);
    $migrated = $service->qrTokenForPrint($student, $admin);
    expect($migrated)->not->toBe($first)
        ->and($service->qrTokenForPrint($student, $admin))->toBe($migrated);
});
