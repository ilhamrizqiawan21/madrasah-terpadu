<?php

declare(strict_types=1);

namespace App\Services\Ppdb;

use App\Enums\PpdbDocumentStatus;
use App\Enums\Role;
use App\Models\PpdbApplicant;
use App\Models\PpdbApplicantDocument;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
use App\Support\PhoneNumber;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Penulis alur Portal Pendaftar PPDB (ADR-052): unggah/ganti berkas persyaratan
 * oleh pendaftar/wali/panitia serta verifikasi berkas oleh panitia.
 */
final class PpdbPortalService
{
    private const DOCUMENT_DIR = 'ppdb/documents';

    /** @var list<string> */
    private const ALLOWED_MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Pastikan pengguna berhak mengakses data pendaftar (akun siswa terkait, wali terhubung,
     * atau panitia dengan izin `ppdb.manage` pada unit yang sesuai).
     *
     * @throws ModelNotFoundException<PpdbApplicant>
     */
    public function assertCanAccessApplicant(PpdbApplicant $applicant, User $actor): void
    {
        if ($actor->hasRole(Role::Student->value) && $applicant->user_id !== null && $applicant->user_id === $actor->id) {
            return;
        }

        if ($actor->hasRole(Role::Guardian->value) && $this->guardianOwnsApplicant($applicant, $actor)) {
            return;
        }

        if ($actor->can('ppdb.manage') && UnitScope::allows($actor, $applicant->unit_id)) {
            return;
        }

        throw (new ModelNotFoundException)->setModel(PpdbApplicant::class, [$applicant->id]);
    }

    /**
     * Unggah atau ganti berkas persyaratan pada slot tertentu.
     * Hanya slot yang belum berstatus `accepted` yang dapat diganti, dan tidak melewati `verification_deadline`
     * (kecuali oleh panitia). Berkas lama dihapus dari disk setelah commit.
     */
    public function uploadDocument(PpdbApplicant $applicant, string $requirement, UploadedFile $file, User $actor): PpdbApplicantDocument
    {
        $this->assertCanAccessApplicant($applicant, $actor);

        if ($applicant->status === PpdbApplicant::CONVERTED) {
            throw ValidationException::withMessages(['document' => 'Pendaftar sudah menjadi siswa; berkas tidak dapat diubah.']);
        }

        $wave = $applicant->wave;
        $matchedSlot = $this->findRequirementSlot($wave->requirementSlots(), $requirement);
        if ($matchedSlot === null) {
            throw ValidationException::withMessages(['requirement' => 'Slot persyaratan berkas tidak ditemukan pada gelombang ini.']);
        }

        if (! $actor->can('ppdb.manage') && $wave->verification_deadline !== null && $this->today()->gt($wave->verification_deadline)) {
            throw ValidationException::withMessages(['document' => 'Batas waktu unggah dan perbaikan berkas telah berakhir.']);
        }

        $this->validateDocumentFile($file);

        $disk = Storage::disk('local');
        $newPath = $disk->putFile(self::DOCUMENT_DIR, $file);
        if ($newPath === false) {
            throw ValidationException::withMessages(['document' => 'Berkas persyaratan gagal disimpan. Coba kirim ulang.']);
        }

        $canonicalRequirement = $matchedSlot['label'];

        try {
            return DB::transaction(function () use ($applicant, $canonicalRequirement, $file, $newPath, $actor, $disk): PpdbApplicantDocument {
                PpdbApplicant::query()->whereKey($applicant->id)->lockForUpdate()->firstOrFail();

                $existing = PpdbApplicantDocument::query()
                    ->where('ppdb_applicant_id', $applicant->id)
                    ->where('requirement', $canonicalRequirement)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    if ($existing->status === PpdbDocumentStatus::Accepted) {
                        throw ValidationException::withMessages(['document' => 'Berkas yang sudah diterima tidak dapat diganti.']);
                    }

                    $oldPath = $existing->path;
                    $before = [
                        'original_name' => $existing->original_name,
                        'status' => $existing->status->value,
                    ];

                    $existing->forceFill([
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 150),
                        'path' => $newPath,
                        'mime_type' => (string) $file->getMimeType(),
                        'size' => (int) $file->getSize(),
                        'status' => PpdbDocumentStatus::Pending,
                        'review_note' => null,
                        'reviewed_by' => null,
                        'reviewed_at' => null,
                    ])->save();

                    DB::afterCommit(static fn () => $disk->delete($oldPath));

                    $document = $existing;
                } else {
                    $count = PpdbApplicantDocument::query()->where('ppdb_applicant_id', $applicant->id)->count();
                    if ($count >= PpdbApplicantDocument::MAX_FILES) {
                        throw ValidationException::withMessages(['document' => 'Jumlah maksimal berkas telah tercapai.']);
                    }

                    $before = null;
                    $document = PpdbApplicantDocument::query()->create([
                        'ppdb_applicant_id' => $applicant->id,
                        'requirement' => $canonicalRequirement,
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 150),
                        'path' => $newPath,
                        'mime_type' => (string) $file->getMimeType(),
                        'size' => (int) $file->getSize(),
                        'status' => PpdbDocumentStatus::Pending,
                    ]);
                }

                $this->audit->record(
                    'ppdb.document_uploaded',
                    $document,
                    $before,
                    [
                        'ppdb_applicant_id' => $applicant->id,
                        'requirement' => $canonicalRequirement,
                        'original_name' => $document->original_name,
                        'status' => $document->status->value,
                    ],
                    $actor->id,
                );

                return $document;
            });
        } catch (\Throwable $e) {
            $disk->delete($newPath);
            throw $e;
        }
    }

    /**
     * Panitia menerima atau meminta perbaikan berkas persyaratan. Alasan wajib bila meminta perbaikan.
     *
     * @throws AuthorizationException
     */
    public function reviewDocument(PpdbApplicantDocument $document, PpdbDocumentStatus $status, ?string $note, User $actor): PpdbApplicantDocument
    {
        $document->loadMissing('applicant');

        if (! $actor->can('ppdb.manage') || ! UnitScope::allows($actor, $document->applicant->unit_id)) {
            throw new AuthorizationException('Anda tidak berhak memverifikasi berkas pendaftar di unit ini.');
        }

        if ($document->applicant->status === PpdbApplicant::CONVERTED) {
            throw ValidationException::withMessages(['document' => 'Pendaftar sudah menjadi siswa; status berkas tidak dapat diubah.']);
        }

        if (! in_array($status, [PpdbDocumentStatus::Accepted, PpdbDocumentStatus::Revision], true)) {
            throw ValidationException::withMessages(['status' => 'Status verifikasi berkas tidak valid.']);
        }

        $cleanNote = $note !== null && trim($note) !== '' ? trim($note) : null;
        if ($status === PpdbDocumentStatus::Revision && $cleanNote === null) {
            throw ValidationException::withMessages(['review_note' => 'Alasan perbaikan berkas wajib diisi.']);
        }

        return DB::transaction(function () use ($document, $status, $cleanNote, $actor): PpdbApplicantDocument {
            $locked = PpdbApplicantDocument::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();

            $before = [
                'status' => $locked->status->value,
                'review_note' => $locked->review_note,
            ];

            $locked->forceFill([
                'status' => $status,
                'review_note' => $cleanNote,
                'reviewed_by' => $actor->id,
                'reviewed_at' => CarbonImmutable::now(AppTimezone::name()),
            ])->save();

            $this->audit->record(
                $status === PpdbDocumentStatus::Accepted ? 'ppdb.document_accepted' : 'ppdb.document_revision',
                $locked,
                $before,
                [
                    'status' => $locked->status->value,
                    'review_note' => $locked->review_note,
                ],
                $actor->id,
            );

            return $locked;
        });
    }

    private function guardianOwnsApplicant(PpdbApplicant $applicant, User $actor): bool
    {
        $guardian = $actor->guardian;
        if ($guardian === null) {
            return false;
        }

        if ($applicant->student_id !== null) {
            return $guardian->students()->whereKey($applicant->student_id)->exists();
        }

        $applicantPhone = PpdbService::normalizedGuardianPhone($applicant);
        $guardianPhone = PhoneNumber::normalize($guardian->phone);

        return $applicantPhone !== null && $guardianPhone !== null && $applicantPhone === $guardianPhone;
    }

    private function validateDocumentFile(UploadedFile $file): void
    {
        $size = $file->getSize();
        if ($size === false || $size <= 0 || $size > PpdbApplicantDocument::MAX_KB * 1024) {
            throw ValidationException::withMessages(['document' => 'Ukuran berkas maksimal 5 MB.']);
        }

        $extension = mb_strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $mimeType = mb_strtolower((string) $file->getMimeType());

        if (! in_array($extension, PpdbApplicantDocument::MIMES, true) || ! in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            throw ValidationException::withMessages(['document' => 'Format berkas harus PDF, JPG, atau PNG.']);
        }
    }

    /**
     * @param  list<array{key: int, label: string, required: bool}>  $slots
     * @return array{key: int, label: string, required: bool}|null
     */
    private function findRequirementSlot(array $slots, string $requirement): ?array
    {
        $needle = mb_strtolower(trim($requirement));
        if ($needle === '') {
            return null;
        }

        foreach ($slots as $slot) {
            if (mb_strtolower($slot['label']) === $needle) {
                return $slot;
            }
        }

        return null;
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(AppTimezone::name())->startOfDay();
    }
}
