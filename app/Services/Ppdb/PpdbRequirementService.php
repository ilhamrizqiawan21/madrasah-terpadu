<?php

declare(strict_types=1);

namespace App\Services\Ppdb;

use App\Enums\Permission;
use App\Enums\PpdbDocumentStatus;
use App\Enums\PpdbFlow;
use App\Enums\PpdbRequirementType;
use App\Models\PpdbApplicant;
use App\Models\PpdbApplicantAnswer;
use App\Models\PpdbApplicantDocument;
use App\Models\PpdbWave;
use App\Models\PpdbWaveRequirement;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Definisi persyaratan PPDB berversi (ketik/unggah), jawaban manual, kunci akses pasca-pangkal,
 * serta prasyarat konversi pada alur bertahap (ADR-053 / T-2305).
 */
final class PpdbRequirementService
{
    public const int MAX_ITEMS = 50;

    public const int MAX_ANSWER_LENGTH = 2000;

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Menyimpan definisi persyaratan terstruktur untuk gelombang.
     * Bila sudah ada pendaftar yang memakai versi aktif, buat versi baru agar jawaban/berkas lama tetap utuh.
     *
     * @param  list<array{key: string, label: string, type: string, is_required?: bool, help_text?: string|null}>  $items
     * @return Collection<int, PpdbWaveRequirement>
     *
     * @throws AuthorizationException
     */
    public function saveDefinitions(PpdbWave $wave, array $items, User $actor): Collection
    {
        if (! $actor->can(Permission::StudentsManage->value) || ! UnitScope::allows($actor, $wave->unit_id)) {
            throw new AuthorizationException('Anda tidak berhak mengatur persyaratan gelombang di unit ini.');
        }

        $normalized = $this->normalizeDefinitions($items);

        return DB::transaction(function () use ($wave, $normalized, $actor): Collection {
            /** @var PpdbWave $locked */
            $locked = PpdbWave::query()->whereKey($wave->id)->lockForUpdate()->firstOrFail();

            $currentVersion = max(1, (int) $locked->requirement_version);
            $hasActiveUsage = PpdbApplicant::query()
                ->where('ppdb_wave_id', $locked->id)
                ->where(function ($q) use ($currentVersion): void {
                    $q->where('requirement_version', $currentVersion)
                        ->orWhereHas('answers')
                        ->orWhereHas('documents', static fn ($dq) => $dq->whereNotNull('requirement_key'));
                })
                ->exists();

            $targetVersion = $hasActiveUsage ? $currentVersion + 1 : $currentVersion;

            if (! $hasActiveUsage) {
                PpdbWaveRequirement::query()
                    ->where('ppdb_wave_id', $locked->id)
                    ->where('version', $targetVersion)
                    ->delete();
            } else {
                $locked->forceFill(['requirement_version' => $targetVersion])->save();
            }

            foreach ($normalized as $index => $item) {
                PpdbWaveRequirement::query()->create([
                    'ppdb_wave_id' => $locked->id,
                    'version' => $targetVersion,
                    'key' => $item['key'],
                    'label' => $item['label'],
                    'type' => $item['type'],
                    'is_required' => $item['is_required'],
                    'position' => $index + 1,
                    'help_text' => $item['help_text'],
                ]);
            }

            $this->audit->record(
                'ppdb.requirements_configured',
                $locked,
                ['requirement_version' => $currentVersion],
                ['requirement_version' => $targetVersion, 'count' => count($normalized)],
                $actor->id,
            );

            return $this->definitionsForVersion($locked->id, $targetVersion);
        });
    }

    /**
     * @return Collection<int, PpdbWaveRequirement>
     */
    public function activeDefinitions(PpdbWave $wave): Collection
    {
        return $this->definitionsForVersion($wave->id, max(1, (int) $wave->requirement_version));
    }

    /**
     * @return Collection<int, PpdbWaveRequirement>
     */
    public function definitionsForApplicant(PpdbApplicant $applicant): Collection
    {
        $applicant->loadMissing('wave.requirementDefinitions');
        $version = $applicant->requirement_version ?? max(1, (int) $applicant->wave->requirement_version);

        return $applicant->wave->requirementDefinitions->where('version', $version)->values();
    }

    /**
     * @return Collection<int, PpdbWaveRequirement>
     */
    public function definitionsForVersion(int $waveId, int $version): Collection
    {
        return PpdbWaveRequirement::query()
            ->where('ppdb_wave_id', $waveId)
            ->where('version', $version)
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    public function isUnlocked(PpdbApplicant $applicant): bool
    {
        $applicant->loadMissing(['wave', 'entranceBill']);

        if ($applicant->isExpired()) {
            return false;
        }

        if ($applicant->wave->flow === PpdbFlow::Legacy) {
            return true;
        }

        return $applicant->disqualified_at === null
            && $applicant->isResultAnnounced()
            && $applicant->decision === 'passed'
            && $applicant->entranceBill !== null
            && $applicant->entranceBill->isPaid();
    }

    /**
     * Validasi kunci tahap persyaratan. Berlaku untuk pendaftar, wali, maupun unggah/isi atas nama oleh panitia.
     *
     * @throws AuthorizationException
     */
    public function assertCanSubmit(PpdbApplicant $applicant, User $actor): void
    {
        app(PpdbPortalService::class)->assertCanAccessApplicant($applicant, $actor);

        if ($applicant->status === PpdbApplicant::CONVERTED) {
            throw ValidationException::withMessages(['requirements' => 'Pendaftar sudah menjadi siswa; persyaratan tidak dapat diubah.']);
        }

        $applicant->assertNotDisqualified();
        $applicant->assertNotExpired();
        $applicant->loadMissing(['wave', 'entranceBill']);

        if ($applicant->wave->flow === PpdbFlow::Staged) {
            if (! $this->isUnlocked($applicant)) {
                throw ValidationException::withMessages(['requirements' => 'Tahap persyaratan hanya terbuka setelah dinyatakan lulus dan uang pangkal lunas.']);
            }

            if (
                ! $actor->can(Permission::StudentsManage->value)
                && $applicant->wave->reregistration_deadline !== null
                && $this->today()->gt($applicant->wave->reregistration_deadline)
            ) {
                throw ValidationException::withMessages(['requirements' => 'Batas waktu melengkapi persyaratan telah berakhir.']);
            }
        }
    }

    /**
     * Menyimpan jawaban isian ketik persyaratan untuk pendaftar.
     *
     * @param  array<string, string|null>  $answers  peta key => nilai jawaban
     * @return Collection<int, PpdbApplicantAnswer>
     *
     * @throws AuthorizationException
     */
    public function saveAnswers(PpdbApplicant $applicant, array $answers, User $actor): Collection
    {
        $this->assertCanSubmit($applicant, $actor);

        return DB::transaction(function () use ($applicant, $answers, $actor): Collection {
            /** @var PpdbApplicant $locked */
            $locked = PpdbApplicant::query()
                ->with(['wave', 'entranceBill'])
                ->whereKey($applicant->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanSubmit($locked, $actor);

            $version = $this->pinVersion($locked);
            $textDefs = $this->definitionsForVersion($locked->ppdb_wave_id, $version)
                ->where('type', PpdbRequirementType::Text)
                ->keyBy('key');

            if ($textDefs->isEmpty()) {
                throw ValidationException::withMessages(['answers' => 'Gelombang ini belum memiliki persyaratan isian ketik.']);
            }

            $savedKeys = [];
            foreach ($answers as $key => $rawValue) {
                $cleanKey = trim((string) $key);
                if (! $textDefs->has($cleanKey)) {
                    throw ValidationException::withMessages(['answers' => "Kolom persyaratan '{$cleanKey}' tidak terdaftar pada versi persyaratan pendaftar."]);
                }

                $value = $rawValue === null ? null : trim((string) $rawValue);
                if ($value !== null && mb_strlen($value) > self::MAX_ANSWER_LENGTH) {
                    throw ValidationException::withMessages(["answers.{$cleanKey}" => 'Jawaban terlalu panjang (maksimal 2000 karakter).']);
                }

                PpdbApplicantAnswer::query()->updateOrCreate(
                    [
                        'ppdb_applicant_id' => $locked->id,
                        'requirement_key' => $cleanKey,
                    ],
                    [
                        'requirement_version' => $version,
                        'value' => $value === '' ? null : $value,
                        'updated_by' => $actor->id,
                    ],
                );
                $savedKeys[] = $cleanKey;
            }

            $this->audit->record(
                'ppdb.requirements_saved',
                $locked,
                null,
                ['version' => $version, 'keys' => $savedKeys],
                $actor->id,
            );

            return $locked->answers()->get();
        });
    }

    /**
     * Memastikan versi persyaratan pendaftar terkunci pada versi aktif gelombang saat pertama kali melengkapi.
     */
    public function pinVersion(PpdbApplicant $lockedApplicant): int
    {
        $lockedApplicant->loadMissing('wave');
        if ($lockedApplicant->requirement_version !== null) {
            return (int) $lockedApplicant->requirement_version;
        }

        $version = max(1, (int) $lockedApplicant->wave->requirement_version);
        $lockedApplicant->forceFill(['requirement_version' => $version])->save();

        return $version;
    }

    /**
     * Gate konversi untuk alur bertahap (ADR-053 butir 7):
     * wajib lulus diumumkan + uang pangkal lunas + seluruh isian wajib terisi & berkas wajib berstatus accepted.
     */
    public function assertReadyForConversion(PpdbApplicant $applicant): void
    {
        $applicant->loadMissing(['wave', 'entranceBill', 'answers', 'documents']);

        if ($applicant->wave->flow === PpdbFlow::Legacy) {
            return;
        }

        $reasons = $this->missingConversionReasons($applicant);
        if ($reasons !== []) {
            throw ValidationException::withMessages([
                'applicant_ids' => "{$applicant->name} belum memenuhi syarat konversi: ".implode('; ', $reasons).'.',
            ]);
        }
    }

    /**
     * @return list<string>
     */
    public function missingConversionReasons(PpdbApplicant $applicant): array
    {
        $applicant->loadMissing(['wave', 'entranceBill', 'answers', 'documents']);

        if ($applicant->wave->flow === PpdbFlow::Legacy) {
            return [];
        }

        $reasons = [];

        if ($applicant->disqualified_at !== null) {
            $reasons[] = 'pendaftaran sudah gugur';
        }
        if (! $applicant->isResultAnnounced() || $applicant->decision !== 'passed') {
            $reasons[] = 'hasil kelulusan belum diumumkan';
        }
        if ($applicant->entranceBill === null || ! $applicant->entranceBill->isPaid()) {
            $reasons[] = 'uang pangkal belum lunas';
        }

        $definitions = $this->definitionsForApplicant($applicant);
        $answersByKey = $applicant->answers->keyBy('requirement_key');

        foreach ($definitions as $def) {
            if (! $def->is_required) {
                continue;
            }

            if ($def->type === PpdbRequirementType::Text) {
                $answer = $answersByKey->get($def->key);
                if (! $answer instanceof PpdbApplicantAnswer || trim((string) $answer->value) === '') {
                    $reasons[] = "isian wajib '{$def->label}' belum diisi";
                }
            } else {
                $doc = $this->matchDocument($applicant->documents, $def);
                if ($doc === null) {
                    $reasons[] = "berkas wajib '{$def->label}' belum diunggah";
                } elseif ($doc->status !== PpdbDocumentStatus::Accepted) {
                    $reasons[] = "berkas wajib '{$def->label}' belum diterima panitia";
                }
            }
        }

        return $reasons;
    }

    /**
     * Data yang sudah diisi saat mendaftar, sebagai isian awal agar wali tidak mengetik ulang.
     * Baru tersimpan sebagai jawaban setelah tombol simpan ditekan.
     */
    private function suggestedAnswer(PpdbApplicant $applicant, string $key): ?string
    {
        $value = match ($key) {
            'nisn' => $applicant->nisn,
            'nama_lengkap' => $applicant->name,
            'tempat_lahir' => $applicant->birth_place,
            'tanggal_lahir' => $applicant->birth_date?->translatedFormat('j F Y'),
            'jenis_kelamin' => $applicant->gender === 'L' ? 'Laki-laki' : 'Perempuan',
            'agama' => $applicant->religion,
            'nomor_kk' => $applicant->family_card_number,
            'alamat' => $applicant->address,
            'nama_ayah' => $applicant->father_name,
            'pekerjaan_ayah' => $applicant->father_occupation,
            'nama_ibu' => $applicant->mother_name,
            'pekerjaan_ibu' => $applicant->mother_occupation,
            'kontak' => $applicant->parent_phone ?? $applicant->guardian_phone,
            default => null,
        };

        return $value === '' ? null : $value;
    }

    /**
     * Kekurangan persyaratan dalam satu kalimat untuk tabel panitia.
     *
     * @param  array{text_items: list<array{required: bool, value: string|null}>, file_items: list<array{required: bool, document: array{status: string}|null}>}  $summary
     */
    public static function shortMissing(array $summary, bool $entrancePaid): ?string
    {
        if (! $entrancePaid) {
            return 'Uang pangkal belum lunas';
        }
        $texts = count(array_filter($summary['text_items'], static fn (array $t): bool => $t['required'] && trim((string) $t['value']) === ''));
        $required = array_filter($summary['file_items'], static fn (array $f): bool => $f['required']);
        $absent = count(array_filter($required, static fn (array $f): bool => $f['document'] === null));
        $review = count(array_filter($required, static fn (array $f): bool => $f['document'] !== null && $f['document']['status'] !== PpdbDocumentStatus::Accepted->value));
        $parts = array_filter([
            $texts > 0 ? "{$texts} isian belum diisi" : null,
            $absent > 0 ? "{$absent} berkas belum diunggah" : null,
            $review > 0 ? "{$review} berkas belum diterima" : null,
        ]);

        return $parts === [] ? null : implode(', ', $parts);
    }

    /**
     * Ringkasan persyaratan terstruktur + dokumen lama untuk tampilan portal & panitia (T-2305 / T-2306).
     *
     * @return array{
     *   flow: string,
     *   unlocked: bool,
     *   lock_reason: string|null,
     *   version: int,
     *   deadline: string|null,
     *   deadline_passed: bool,
     *   text_items: list<array{key: string, label: string, required: bool, help_text: string|null, value: string|null, suggested: string|null, updated_at: string|null}>,
     *   file_items: list<array{key: string, label: string, required: bool, help_text: string|null, document: array{id: int, original_name: string, size: int, status: string, status_label: string, review_note: string|null, reviewed_at: string|null}|null}>,
     *   legacy_documents: list<array{id: int, requirement: string|null, original_name: string, size: int, status: string, status_label: string, review_note: string|null, reviewed_at: string|null}>,
     *   ready_for_conversion: bool,
     *   missing_reasons: list<string>
     * }
     */
    public function summaryForApplicant(PpdbApplicant $applicant): array
    {
        $applicant->loadMissing(['wave', 'entranceBill', 'answers', 'documents']);
        $wave = $applicant->wave;
        $unlocked = $this->isUnlocked($applicant);
        $version = $applicant->requirement_version ?? max(1, (int) $wave->requirement_version);
        $definitions = $this->definitionsForVersion($wave->id, $version);
        $answersByKey = $applicant->answers->keyBy('requirement_key');

        $lockReason = null;
        if (! $unlocked) {
            if ($applicant->disqualified_at !== null) {
                $lockReason = 'Pendaftaran telah gugur.';
            } elseif (! $applicant->isResultAnnounced() || $applicant->decision !== 'passed') {
                $lockReason = 'Persyaratan terbuka setelah hasil seleksi dinyatakan lulus.';
            } else {
                $lockReason = 'Lunasi uang pangkal terlebih dahulu untuk membuka tahap persyaratan.';
            }
        }

        $textItems = [];
        $fileItems = [];
        $matchedDocIds = [];

        foreach ($definitions as $def) {
            if ($def->type === PpdbRequirementType::Text) {
                /** @var PpdbApplicantAnswer|null $ans */
                $ans = $answersByKey->get($def->key);
                $textItems[] = [
                    'key' => $def->key,
                    'label' => $def->label,
                    'required' => $def->is_required,
                    'help_text' => $def->help_text,
                    'value' => $ans?->value,
                    'suggested' => $this->suggestedAnswer($applicant, $def->key),
                    'updated_at' => $ans?->updated_at?->toIso8601String(),
                ];
            } else {
                $doc = $this->matchDocument($applicant->documents, $def);
                if ($doc !== null) {
                    $matchedDocIds[] = $doc->id;
                }
                $fileItems[] = [
                    'key' => $def->key,
                    'label' => $def->label,
                    'required' => $def->is_required,
                    'help_text' => $def->help_text,
                    'document' => $doc !== null ? [
                        'id' => $doc->id,
                        'original_name' => $doc->original_name,
                        'size' => $doc->size,
                        'status' => $doc->status->value,
                        'status_label' => $doc->status->label(),
                        'review_note' => $doc->review_note,
                        'reviewed_at' => $doc->reviewed_at?->toIso8601String(),
                    ] : null,
                ];
            }
        }

        $legacyDocuments = [];
        foreach ($applicant->documents as $doc) {
            if (in_array($doc->id, $matchedDocIds, true)) {
                continue;
            }
            $legacyDocuments[] = [
                'id' => $doc->id,
                'requirement' => $doc->requirement,
                'original_name' => $doc->original_name,
                'size' => $doc->size,
                'status' => $doc->status->value,
                'status_label' => $doc->status->label(),
                'review_note' => $doc->review_note,
                'reviewed_at' => $doc->reviewed_at?->toIso8601String(),
            ];
        }

        $missingReasons = $this->missingConversionReasons($applicant);
        $deadline = $wave->reregistration_deadline;

        return [
            'flow' => $wave->flow->value,
            'unlocked' => $unlocked,
            'lock_reason' => $lockReason,
            'version' => $version,
            'deadline' => $deadline?->toDateString(),
            'deadline_passed' => $deadline !== null && $this->today()->gt($deadline),
            'text_items' => $textItems,
            'file_items' => $fileItems,
            'legacy_documents' => $legacyDocuments,
            'ready_for_conversion' => $missingReasons === [],
            'missing_reasons' => $missingReasons,
        ];
    }

    /**
     * @param  Collection<int, PpdbApplicantDocument>  $documents
     */
    public function matchDocument(Collection $documents, PpdbWaveRequirement $def): ?PpdbApplicantDocument
    {
        /** @var PpdbApplicantDocument|null $byKey */
        $byKey = $documents->first(static fn (PpdbApplicantDocument $d): bool => $d->requirement_key === $def->key);
        if ($byKey !== null) {
            return $byKey;
        }

        /** @var PpdbApplicantDocument|null $byLabel */
        $byLabel = $documents->first(
            static fn (PpdbApplicantDocument $d): bool => $d->requirement_key === null
                && mb_strtolower(trim((string) $d->requirement)) === mb_strtolower(trim($def->label)),
        );

        return $byLabel;
    }

    /**
     * @param  list<array{key: string, label: string, type: string, is_required?: bool, help_text?: string|null}>  $items
     * @return list<array{key: string, label: string, type: PpdbRequirementType, is_required: bool, help_text: string|null}>
     */
    private function normalizeDefinitions(array $items): array
    {
        if (count($items) > self::MAX_ITEMS) {
            throw ValidationException::withMessages(['items' => 'Jumlah persyaratan maksimal '.self::MAX_ITEMS.' butir.']);
        }

        $normalized = [];
        $seenKeys = [];
        $fileCount = 0;

        foreach ($items as $idx => $item) {
            $key = mb_strtolower(trim($item['key']));
            if (! preg_match('/^[a-z0-9][a-z0-9_]{0,63}$/', $key)) {
                throw ValidationException::withMessages(["items.{$idx}.key" => 'Kunci persyaratan hanya boleh huruf kecil, angka, dan garis bawah (maks 64 karakter).']);
            }
            if (isset($seenKeys[$key])) {
                throw ValidationException::withMessages(["items.{$idx}.key" => "Kunci persyaratan '{$key}' duplikat."]);
            }
            $seenKeys[$key] = true;

            $label = trim($item['label']);
            if ($label === '' || mb_strlen($label) > 120) {
                throw ValidationException::withMessages(["items.{$idx}.label" => 'Label persyaratan wajib diisi (maks 120 karakter).']);
            }

            $type = PpdbRequirementType::tryFrom($item['type']);
            if ($type === null) {
                throw ValidationException::withMessages(["items.{$idx}.type" => 'Jenis persyaratan harus isian ketik (text) atau unggah berkas (file).']);
            }

            if ($type === PpdbRequirementType::File) {
                $fileCount++;
                if ($fileCount > PpdbApplicantDocument::MAX_FILES) {
                    throw ValidationException::withMessages(['items' => 'Jumlah persyaratan unggah berkas maksimal '.PpdbApplicantDocument::MAX_FILES.' berkas.']);
                }
            }

            $helpText = isset($item['help_text']) && trim((string) $item['help_text']) !== ''
                ? mb_substr(trim((string) $item['help_text']), 0, 255)
                : null;

            $normalized[] = [
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'is_required' => (bool) ($item['is_required'] ?? true),
                'help_text' => $helpText,
            ];
        }

        return $normalized;
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(AppTimezone::name())->startOfDay();
    }
}
