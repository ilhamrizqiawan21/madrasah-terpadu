<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SelectionAttendance;
use App\Models\Concerns\BelongsToStudent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Calon siswa PPDB. Ditulis hanya lewat App\Services\Ppdb\PpdbService.
 *
 * Status: registered (belum bayar formulir) → paid (lunas administrasi) → converted (sudah jadi siswa).
 * Keputusan seleksi: pending | passed | failed.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $ppdb_wave_id
 * @property string $registration_number
 * @property string|null $nisn
 * @property string $name
 * @property string $gender
 * @property string|null $birth_place
 * @property CarbonImmutable|null $birth_date
 * @property string|null $religion
 * @property string|null $family_card_number
 * @property string|null $address
 * @property string|null $father_name
 * @property string|null $father_occupation
 * @property string|null $mother_name
 * @property string|null $mother_occupation
 * @property string|null $parent_phone
 * @property string $guardian_type
 * @property string|null $guardian_name
 * @property string|null $guardian_relation
 * @property string|null $guardian_phone
 * @property list<int>|null $sibling_student_ids
 * @property string|null $photo_path
 * @property string $status
 * @property string $source office | online
 * @property int $fee_amount
 * @property CarbonImmutable|null $fee_paid_at
 * @property int|null $fee_received_by
 * @property int|null $academic_score
 * @property int|null $interview_score
 * @property string $decision
 * @property string|null $decision_note
 * @property int|null $student_id
 * @property int|null $user_id
 * @property CarbonImmutable|null $converted_at
 * @property CarbonImmutable|null $reregistered_at
 * @property int|null $requirement_version
 * @property int|null $created_by
 * @property int|null $selection_session_id
 * @property CarbonImmutable|null $selection_booked_at
 * @property SelectionAttendance $selection_attendance
 * @property CarbonImmutable|null $selection_attended_at
 * @property CarbonImmutable|null $disqualified_at
 * @property CarbonImmutable|null $result_announced_at
 * @property string|null $disqualification_reason
 * @property CarbonImmutable|null $deleted_at
 * @property int|null $deleted_by
 * @property string|null $delete_reason
 * @property-read PpdbSelectionSession|null $selectionSession
 * @property-read PpdbEntranceBill|null $entranceBill
 * @property-read Collection<int, PpdbEntranceBill> $entranceBills
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, PpdbApplicantDocument> $documents
 * @property-read Collection<int, PpdbApplicantAnswer> $answers
 * @property-read Collection<int, PaymentOrder> $paymentOrders
 * @property-read Unit $unit
 * @property-read PpdbWave $wave
 * @property-read Student|null $student
 * @property-read User|null $user
 * @property-read User|null $feeReceiver
 * @property-read User|null $deletedBy
 */
#[Fillable([
    'unit_id', 'ppdb_wave_id', 'registration_number', 'nisn', 'name', 'gender', 'birth_place', 'birth_date', 'religion',
    'family_card_number', 'address', 'father_name', 'father_occupation', 'mother_name', 'mother_occupation', 'parent_phone',
    'guardian_type', 'guardian_name', 'guardian_relation', 'guardian_phone', 'sibling_student_ids', 'photo_path', 'created_by',
])]
class PpdbApplicant extends Model
{
    use BelongsToStudent, SoftDeletes;

    public const REGISTERED = 'registered';

    public const PAID = 'paid';

    public const CONVERTED = 'converted';

    public const SOURCE_OFFICE = 'office';

    public const SOURCE_ONLINE = 'online';

    public const STATUSES = [
        self::REGISTERED => 'Belum bayar formulir',
        self::PAID => 'Formulir lunas',
        self::CONVERTED => 'Sudah jadi siswa',
    ];

    public const DECISIONS = ['pending' => 'Belum dinilai', 'passed' => 'Lulus seleksi', 'failed' => 'Tidak lulus'];

    public static function decisionLabel(?string $decision): string
    {
        return match ($decision) {
            'passed', 'accepted' => self::DECISIONS['passed'],
            'failed', 'rejected' => self::DECISIONS['failed'],
            'pending', null => self::DECISIONS['pending'],
            default => $decision,
        };
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'selection_booked_at' => 'immutable_datetime',
            'selection_attended_at' => 'immutable_datetime',
            'selection_attendance' => SelectionAttendance::class,
            'disqualified_at' => 'immutable_datetime',
            'result_announced_at' => 'immutable_datetime',
            'birth_date' => 'immutable_date',
            'fee_paid_at' => 'immutable_datetime',
            'converted_at' => 'immutable_datetime',
            'reregistered_at' => 'immutable_datetime',
            'requirement_version' => 'integer',
            'sibling_student_ids' => 'array',
            'fee_amount' => 'integer',
            'academic_score' => 'integer',
            'interview_score' => 'integer',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<PpdbWave, $this>
     */
    public function wave(): BelongsTo
    {
        return $this->belongsTo(PpdbWave::class, 'ppdb_wave_id');
    }

    /**
     * @return HasMany<PpdbApplicantDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(PpdbApplicantDocument::class)->orderBy('id');
    }

    /**
     * @return HasMany<PpdbApplicantAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(PpdbApplicantAnswer::class)->orderBy('id');
    }

    /**
     * @return HasMany<PaymentOrder, $this>
     */
    public function paymentOrders(): HasMany
    {
        return $this->hasMany(PaymentOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function feeReceiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fee_received_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function average(): ?float
    {
        if ($this->academic_score === null || $this->interview_score === null) {
            return null;
        }

        return round(($this->academic_score + $this->interview_score) / 2, 1);
    }

    public function isPaid(): bool
    {
        return $this->status !== self::REGISTERED;
    }

    /** @return BelongsTo<PpdbSelectionSession, $this> */
    public function selectionSession(): BelongsTo
    {
        return $this->belongsTo(PpdbSelectionSession::class, 'selection_session_id');
    }

    /**
     * Hasil seleksi pendaftar ini sudah terlihat di portal (ADR-060). Gelombang bertahap mengumumkan per
     * pendaftar (`result_announced_at`); gelombang legacy dan gelombang bertahap lama yang sudah diumumkan
     * per gelombang memakai `ppdb_waves.announced_at`.
     */
    public function isResultAnnounced(): bool
    {
        return $this->result_announced_at !== null || $this->wave->isAnnounced();
    }

    public function assertNotDisqualified(): void
    {
        if ($this->disqualified_at !== null) {
            throw ValidationException::withMessages(['applicant' => 'Pendaftaran ini sudah gugur. Silakan membuat pendaftaran baru.']);
        }
    }

    public function isExpired(): bool
    {
        if ($this->status === self::CONVERTED) {
            return false;
        }

        $this->loadMissing('wave.academicYear');

        return $this->wave->hasAcademicYearStarted();
    }

    public function assertNotExpired(): void
    {
        if ($this->isExpired()) {
            throw ValidationException::withMessages(['applicant' => 'Pendaftaran telah berakhir karena tahun ajaran sudah dimulai. Silakan mendaftar pada tahun ajaran berikutnya.']);
        }
    }

    /** @return HasOne<PpdbEntranceBill, $this> */
    public function entranceBill(): HasOne
    {
        return $this->hasOne(PpdbEntranceBill::class, 'ppdb_applicant_id')->whereNull('voided_at');
    }

    /** @return HasMany<PpdbEntranceBill, $this> */
    public function entranceBills(): HasMany
    {
        return $this->hasMany(PpdbEntranceBill::class, 'ppdb_applicant_id')->orderBy('id');
    }
}
