<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\StudentCardKind;
use App\Models\StaffCard;
use App\Models\Student;
use App\Models\StudentCard;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Pengelolaan kartu QR & RFID siswa (T-501, ADR-008, ADR-022).
 *
 * Token QR = 32 byte acak (64 hex); UID RFID dinormalisasi (huruf besar tanpa pemisah).
 * Scan dicocokkan lewat hash SHA-256. ADR-038: paling banyak satu kartu aktif PER JENIS
 * (QR dan RFID boleh aktif bersamaan); token QR disimpan juga terenkripsi sehingga cetak
 * ulang memakai QR yang sama. QR baru hanya lewat `issueQr` (tombol "kartu hilang").
 */
final class StudentCardService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public static function hashToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    public static function normalizeRfidUid(string $rawUid): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $rawUid));
    }

    /**
     * Menerbitkan kartu QR baru (token mentah dikembalikan sekali untuk cetak/tampil).
     *
     * @return array{card: StudentCard, token: string}
     */
    public function issueQr(Student $student, User $actor): array
    {
        $rawToken = bin2hex(random_bytes(32));
        $hash = self::hashToken($rawToken);

        $card = DB::transaction(function () use ($student, $actor, $hash, $rawToken): StudentCard {
            Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            $revokedCount = $this->revokeActiveCards($student, StudentCardKind::Qr);

            $card = StudentCard::query()->create([
                'student_id' => $student->id,
                'kind' => StudentCardKind::Qr,
                'token_hash' => $hash,
                'token_encrypted' => $rawToken,
                'issued_at' => now(),
                'revoked_at' => null,
                'issued_by' => $actor->id,
            ]);

            $this->auditLogger->record(
                action: 'student_card_issued',
                subject: $student,
                after: [
                    'card_id' => $card->id,
                    'kind' => StudentCardKind::Qr->value,
                    'revoked_previous' => $revokedCount,
                ],
                userId: $actor->id,
            );

            return $card;
        });

        return [
            'card' => $card,
            'token' => $rawToken,
        ];
    }

    /**
     * Token QR untuk dicetak: memakai kartu QR aktif bila tokennya tersimpan, sehingga kartu
     * cetakan sebelumnya tetap berlaku. QR baru hanya dibuat bila belum ada (atau kartu lama
     * terbit sebelum ADR-038 dan tokennya tidak tersimpan: sekali ganti, sesudahnya stabil).
     */
    public function qrTokenForPrint(Student $student, User $actor): string
    {
        $active = StudentCard::query()
            ->where('student_id', $student->id)
            ->where('kind', StudentCardKind::Qr->value)
            ->active()
            ->latest('id')
            ->first();

        if ($active !== null && $active->token_encrypted !== null && $active->token_encrypted !== '') {
            return $active->token_encrypted;
        }

        return $this->issueQr($student, $actor)['token'];
    }

    /**
     * Mendaftarkan kartu RFID lama dengan UID yang dinormalisasi dan di-hash SHA-256.
     */
    public function registerRfid(Student $student, string $rawUid, User $actor): StudentCard
    {
        $normalized = self::normalizeRfidUid($rawUid);

        if (strlen($normalized) < 4 || strlen($normalized) > 32) {
            throw new DomainException('UID RFID harus terdiri dari 4–32 karakter alfanumerik.');
        }

        $hash = self::hashToken($normalized);

        return DB::transaction(function () use ($student, $actor, $hash): StudentCard {
            Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            // ADR-071: hanya kartu AKTIF yang mengunci UID; kartu yang sudah dicabut boleh
            // didaftarkan ulang (riwayatnya tetap). Scope siswa-ada dilepas supaya kartu aktif
            // milik siswa yang sudah dihapus tetap terdeteksi.
            $activeOwner = StudentCard::query()
                ->withoutGlobalScope(StudentCard::SCOPE_EXISTING_STUDENT)
                ->active()
                ->where('token_hash', $hash)
                ->lockForUpdate()
                ->first();

            if ($activeOwner !== null) {
                throw new DomainException($this->activeDuplicateMessage($activeOwner, $student));
            }

            // ADR-071 butir 2: satu UID tidak boleh aktif sekaligus di kartu siswa dan kartu pegawai.
            $activeStaffCard = StaffCard::query()
                ->active()
                ->where('token_hash', $hash)
                ->lockForUpdate()
                ->first();

            if ($activeStaffCard !== null) {
                throw new DomainException($this->activeStaffDuplicateMessage($activeStaffCard));
            }

            $revokedCount = $this->revokeActiveCards($student, StudentCardKind::Rfid);

            try {
                $card = StudentCard::query()->create([
                    'student_id' => $student->id,
                    'kind' => StudentCardKind::Rfid,
                    'token_hash' => $hash,
                    'issued_at' => now(),
                    'revoked_at' => null,
                    'issued_by' => $actor->id,
                ]);
            } catch (UniqueConstraintViolationException) {
                // Pendaftaran bersamaan UID yang sama oleh petugas lain.
                throw new DomainException('UID kartu RFID baru saja didaftarkan pada siswa lain. Muat ulang lalu periksa.');
            }

            $this->auditLogger->record(
                action: 'student_card_issued',
                subject: $student,
                after: [
                    'card_id' => $card->id,
                    'kind' => StudentCardKind::Rfid->value,
                    'revoked_previous' => $revokedCount,
                ],
                userId: $actor->id,
            );

            return $card;
        });
    }

    /** Mencabut kartu aktif; tanpa `$kind` semua kartu aktif siswa dicabut. */
    public function revokeActive(Student $student, User $actor, ?StudentCardKind $kind = null): int
    {
        return DB::transaction(function () use ($student, $actor, $kind): int {
            Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            $revokedCount = $this->revokeActiveCards($student, $kind);

            if ($revokedCount > 0) {
                $this->auditLogger->record(
                    action: 'student_card_revoked',
                    subject: $student,
                    after: ['revoked_count' => $revokedCount, 'kind' => $kind?->value],
                    userId: $actor->id,
                );
            }

            return $revokedCount;
        });
    }

    /**
     * Menghapus permanen seluruh riwayat kartu RFID milik siswa (kartu QR tidak disentuh).
     */
    public function deleteRfid(Student $student, User $actor): int
    {
        return DB::transaction(function () use ($student, $actor): int {
            Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            $deletedCount = StudentCard::query()
                ->where('student_id', $student->id)
                ->where('kind', StudentCardKind::Rfid->value)
                ->delete();

            if ($deletedCount > 0) {
                $this->auditLogger->record(
                    action: 'student_card_deleted',
                    subject: $student,
                    after: [
                        'kind' => StudentCardKind::Rfid->value,
                        'deleted_count' => $deletedCount,
                    ],
                    userId: $actor->id,
                );
            }

            return $deletedCount;
        });
    }

    /**
     * Mencari kartu aktif dari input mentah scanner (token QR atau UID RFID).
     */
    public function findActiveByRawToken(string $rawInput): ?StudentCard
    {
        $trimmed = trim($rawInput);

        if ($trimmed === '') {
            return null;
        }

        $exactHash = self::hashToken($trimmed);

        $card = StudentCard::query()
            ->active()
            ->where('token_hash', $exactHash)
            ->first();

        if ($card !== null) {
            return $card;
        }

        $normalized = self::normalizeRfidUid($trimmed);

        if ($normalized === '' || $normalized === $trimmed) {
            return null;
        }

        return StudentCard::query()
            ->active()
            ->where('kind', StudentCardKind::Rfid->value)
            ->where('token_hash', self::hashToken($normalized))
            ->first();
    }

    /**
     * Kartu yang sudah dicabut/diganti untuk input scan ini (untuk pesan penolakan yang jelas).
     */
    public function findRevokedByRawToken(string $rawInput): ?StudentCard
    {
        $hashes = $this->candidateHashes($rawInput);

        if ($hashes === []) {
            return null;
        }

        return StudentCard::query()
            ->whereNotNull('revoked_at')
            ->whereIn('token_hash', $hashes)
            ->latest('revoked_at')
            ->first();
    }

    /**
     * UID RFID yang bisa didaftarkan dari input scan, atau null bila input bukan UID RFID
     * (mis. token QR 64 hex, atau panjang di luar 4–32 karakter).
     */
    public static function rfidUidFromScan(string $rawInput): ?string
    {
        $trimmed = trim($rawInput);

        if (preg_match('/^[0-9a-f]{64}$/', $trimmed) === 1) {
            return null;
        }

        $normalized = self::normalizeRfidUid($trimmed);

        return strlen($normalized) >= 4 && strlen($normalized) <= 32 ? $normalized : null;
    }

    /**
     * @return list<string>
     */
    private function candidateHashes(string $rawInput): array
    {
        $trimmed = trim($rawInput);

        if ($trimmed === '') {
            return [];
        }

        $normalized = self::normalizeRfidUid($trimmed);

        return array_values(array_unique(array_filter([
            self::hashToken($trimmed),
            $normalized !== '' ? self::hashToken($normalized) : null,
        ])));
    }

    private function activeDuplicateMessage(StudentCard $activeCard, Student $target): string
    {
        if ($activeCard->student_id === $target->id) {
            return "Kartu RFID ini sudah aktif untuk {$target->name}.";
        }

        $owner = Student::query()->withTrashed()->find($activeCard->student_id);

        if ($owner === null || $owner->trashed()) {
            return 'UID kartu RFID masih aktif pada siswa yang sudah dihapus. Hubungi admin untuk mencabutnya.';
        }

        return "UID kartu RFID masih aktif pada kartu {$owner->name} ({$owner->nis}). Cabut dulu kartu itu di Absensi › Kartu Siswa.";
    }

    private function activeStaffDuplicateMessage(StaffCard $activeCard): string
    {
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

    private function revokeActiveCards(Student $student, ?StudentCardKind $kind = null): int
    {
        return StudentCard::query()
            ->where('student_id', $student->id)
            ->whereNull('revoked_at')
            ->when($kind !== null, fn ($q) => $q->where('kind', $kind?->value))
            ->update(['revoked_at' => now()]);
    }
}
