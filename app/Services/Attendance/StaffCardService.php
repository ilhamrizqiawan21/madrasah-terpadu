<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\StaffCard;
use App\Models\Student;
use App\Models\StudentCard;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Pengelolaan kartu RFID pegawai (T-2438, ADR-071).
 *
 * UID RFID dinormalisasi dan di-hash lewat StudentCardService agar satu format dan
 * dapat dicek silang dengan `student_cards`. Hanya kartu aktif yang mengunci UID.
 */
final class StaffCardService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Mendaftarkan kartu RFID untuk pegawai; kartu aktif pegawai sebelumnya otomatis dicabut.
     */
    public function register(User $staff, string $rawUid, User $actor): StaffCard
    {
        $normalized = StudentCardService::normalizeRfidUid($rawUid);

        if (strlen($normalized) < 4 || strlen($normalized) > 32) {
            throw new DomainException('UID RFID harus terdiri dari 4–32 karakter alfanumerik.');
        }

        $hash = StudentCardService::hashToken($normalized);

        return DB::transaction(function () use ($staff, $actor, $hash): StaffCard {
            User::query()->whereKey($staff->id)->lockForUpdate()->firstOrFail();

            $activeStaffCard = StaffCard::query()
                ->active()
                ->where('token_hash', $hash)
                ->lockForUpdate()
                ->first();

            if ($activeStaffCard !== null) {
                throw new DomainException($this->activeStaffDuplicateMessage($activeStaffCard, $staff));
            }

            // Cek silang dengan kartu siswa (lepas global scope existing_student agar kartu
            // aktif milik siswa terhapus tetap terdeteksi).
            $activeStudentCard = StudentCard::query()
                ->withoutGlobalScope(StudentCard::SCOPE_EXISTING_STUDENT)
                ->active()
                ->where('token_hash', $hash)
                ->lockForUpdate()
                ->first();

            if ($activeStudentCard !== null) {
                throw new DomainException($this->activeStudentDuplicateMessage($activeStudentCard));
            }

            $revokedCount = $this->revokeActiveCards($staff);

            try {
                $card = StaffCard::query()->create([
                    'user_id' => $staff->id,
                    'token_hash' => $hash,
                    'issued_at' => now(),
                    'revoked_at' => null,
                    'issued_by' => $actor->id,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new DomainException('UID kartu RFID baru saja didaftarkan pada pegawai lain. Muat ulang lalu periksa.');
            }

            $this->auditLogger->record(
                action: 'staff_card_issued',
                subject: $staff,
                after: [
                    'card_id' => $card->id,
                    'revoked_previous' => $revokedCount,
                ],
                userId: $actor->id,
            );

            return $card;
        });
    }

    /**
     * Mencabut seluruh kartu RFID aktif milik pegawai.
     */
    public function revoke(User $staff, User $actor): int
    {
        return DB::transaction(function () use ($staff, $actor): int {
            User::query()->whereKey($staff->id)->lockForUpdate()->firstOrFail();

            $revokedCount = $this->revokeActiveCards($staff);

            if ($revokedCount > 0) {
                $this->auditLogger->record(
                    action: 'staff_card_revoked',
                    subject: $staff,
                    after: ['revoked_count' => $revokedCount],
                    userId: $actor->id,
                );
            }

            return $revokedCount;
        });
    }

    /**
     * Menghapus permanen seluruh riwayat kartu RFID milik pegawai.
     */
    public function delete(User $staff, User $actor): int
    {
        return DB::transaction(function () use ($staff, $actor): int {
            User::query()->whereKey($staff->id)->lockForUpdate()->firstOrFail();

            $deletedCount = StaffCard::query()
                ->where('user_id', $staff->id)
                ->delete();

            if ($deletedCount > 0) {
                $this->auditLogger->record(
                    action: 'staff_card_deleted',
                    subject: $staff,
                    after: ['deleted_count' => $deletedCount],
                    userId: $actor->id,
                );
            }

            return $deletedCount;
        });
    }

    public function findActiveByRawUid(string $rawUid): ?StaffCard
    {
        $normalized = StudentCardService::normalizeRfidUid($rawUid);

        if (strlen($normalized) < 4 || strlen($normalized) > 32) {
            return null;
        }

        return StaffCard::query()
            ->active()
            ->where('token_hash', StudentCardService::hashToken($normalized))
            ->first();
    }

    public function findRevokedByRawUid(string $rawUid): ?StaffCard
    {
        $normalized = StudentCardService::normalizeRfidUid($rawUid);

        if (strlen($normalized) < 4 || strlen($normalized) > 32) {
            return null;
        }

        return StaffCard::query()
            ->whereNotNull('revoked_at')
            ->where('token_hash', StudentCardService::hashToken($normalized))
            ->latest('revoked_at')
            ->latest('id')
            ->first();
    }

    private function revokeActiveCards(User $staff): int
    {
        return StaffCard::query()
            ->where('user_id', $staff->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    private function activeStaffDuplicateMessage(StaffCard $activeCard, User $target): string
    {
        if ($activeCard->user_id === $target->id) {
            return "Kartu RFID ini sudah aktif untuk {$target->name}.";
        }

        $owner = User::query()
            ->withTrashed()
            ->with('staffProfile')
            ->find($activeCard->user_id);

        if ($owner === null || $owner->trashed()) {
            return 'UID kartu RFID masih aktif pada akun pegawai yang sudah dihapus. Hubungi admin untuk mencabutnya.';
        }

        $nip = $owner->staffProfile?->nip;
        $identity = $nip !== null && $nip !== '' ? "{$owner->name} (NIP {$nip})" : $owner->name;

        return "UID kartu RFID masih aktif pada kartu pegawai {$identity}. Cabut dulu kartu itu di Absensi › Kartu Pegawai.";
    }

    private function activeStudentDuplicateMessage(StudentCard $activeCard): string
    {
        $owner = Student::query()->withTrashed()->find($activeCard->student_id);

        if ($owner === null || $owner->trashed()) {
            return 'UID kartu RFID masih aktif pada siswa yang sudah dihapus. Hubungi admin untuk mencabutnya.';
        }

        return "UID kartu RFID masih aktif pada kartu siswa {$owner->name} ({$owner->nis}). Cabut dulu kartu itu di Absensi › Kartu Siswa.";
    }
}
