<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PpdbFlow;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\ValidationException;

/**
 * Gelombang PPDB per unit dan tahun ajaran (kuota, biaya formulir, syarat berkas).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $academic_year_id
 * @property string $name
 * @property int $quota
 * @property int $form_fee
 * @property int|null $entrance_fee
 * @property int|null $spp_fee_type_id
 * @property array{L: list<array{name: string, amount: int}>, P: list<array{name: string, amount: int}>}|null $entrance_components
 * @property int|null $spp_amount
 * @property int|null $entrance_fee_male
 * @property int|null $entrance_fee_female
 * @property CarbonImmutable|null $entrance_fee_due_at
 * @property string|null $requirements
 * @property int $requirement_version
 * @property CarbonImmutable|null $opens_on
 * @property CarbonImmutable|null $closes_on
 * @property CarbonImmutable|null $verification_deadline
 * @property string|null $test_schedule
 * @property CarbonImmutable|null $announcement_on
 * @property string|null $contact
 * @property CarbonImmutable|null $announced_at
 * @property bool $show_scores
 * @property CarbonImmutable|null $reregistration_deadline
 * @property CarbonImmutable|null $reregistration_final_on
 * @property bool $is_active
 * @property PpdbFlow $flow
 * @property CarbonImmutable|null $selection_booking_deadline
 * @property int|null $min_age_months
 * @property int|null $max_age_months
 * @property array<int|string, list<string>>|null $interview_hours
 * @property int|null $interview_capacity
 * @property int|null $interview_window_days
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Unit $unit
 * @property-read AcademicYear $academicYear
 */
#[Fillable([
    'unit_id', 'academic_year_id', 'name', 'quota', 'form_fee', 'requirements',
    'opens_on', 'closes_on', 'verification_deadline', 'test_schedule', 'announcement_on', 'contact',
    'announced_at', 'show_scores', 'reregistration_deadline', 'reregistration_final_on', 'is_active',
    'flow', 'selection_booking_deadline', 'min_age_months', 'max_age_months',
])]
class PpdbWave extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_UPCOMING = 'upcoming';

    public const STATUS_ENDED = 'ended';

    public const STATUS_FULL = 'full';

    public const STATUS_CLOSED = 'closed';

    public const PUBLIC_STATUSES = [
        self::STATUS_OPEN => 'Dibuka',
        self::STATUS_UPCOMING => 'Belum dibuka',
        self::STATUS_ENDED => 'Lewat batas tanggal',
        self::STATUS_FULL => 'Kuota penuh',
        self::STATUS_CLOSED => 'Ditutup',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'flow' => PpdbFlow::class,
            'selection_booking_deadline' => 'immutable_datetime',
            'quota' => 'integer',
            'form_fee' => 'integer',
            'entrance_fee' => 'integer',
            'entrance_fee_male' => 'integer',
            'spp_fee_type_id' => 'integer',
            'entrance_components' => 'array',
            'spp_amount' => 'integer',
            'entrance_fee_female' => 'integer',
            'entrance_fee_due_at' => 'immutable_datetime',
            'requirement_version' => 'integer',
            'min_age_months' => 'integer',
            'max_age_months' => 'integer',
            'is_active' => 'boolean',
            'opens_on' => 'immutable_date',
            'closes_on' => 'immutable_date',
            'verification_deadline' => 'immutable_date',
            'announcement_on' => 'immutable_date',
            'announced_at' => 'immutable_datetime',
            'show_scores' => 'boolean',
            'reregistration_deadline' => 'immutable_date',
            'reregistration_final_on' => 'immutable_date',
            'interview_hours' => 'array',
            'interview_capacity' => 'integer',
            'interview_window_days' => 'integer',
        ];
    }

    /**
     * Pengaturan wawancara otomatis gelombang ini (ADR-058). Kolom kosong memakai bawaan `config/ppdb.php`.
     *
     * @return array{hours: array<int, list<string>>, capacity: int, window_days: int, duration_minutes: int}
     */
    public function interviewSettings(): array
    {
        /** @var array<int, list<string>> $defaults */
        $defaults = Config::array('ppdb.interview.hours');
        $hours = [];
        foreach (($this->interview_hours ?? $defaults) as $day => $times) {
            $hours[(int) $day] = array_map('strval', $times);
        }
        ksort($hours);

        return [
            'hours' => $hours,
            'capacity' => $this->interview_capacity ?? Config::integer('ppdb.interview.capacity'),
            'window_days' => $this->interview_window_days ?? Config::integer('ppdb.interview.window_days'),
            'duration_minutes' => Config::integer('ppdb.interview.duration_minutes'),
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
     * @return BelongsTo<AcademicYear, $this>
     */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function hasAcademicYearStarted(): bool
    {
        return $this->hasAcademicYearStartedAt(CarbonImmutable::now(AppTimezone::name()));
    }

    /**
     * Batas usia diatur bebas oleh panitia per gelombang (keputusan pemilik 2026-12-05, tanpa angka
     * bawaan di kode). Tolak tanggal lahir di luar batas usia gelombang. Usia dihitung per tanggal mulai
     * tahun ajaran gelombang (umumnya 1 Juli), sesuai kebiasaan juknis PMB madrasah.
     */
    public function assertEligibleAge(?CarbonInterface $birthDate): void
    {
        if ($this->min_age_months === null && $this->max_age_months === null) {
            return;
        }
        $this->loadMissing('academicYear');
        $reference = CarbonImmutable::parse($this->academicYear->starts_on->toDateString(), AppTimezone::name());
        if ($birthDate === null) {
            throw ValidationException::withMessages(['birth_date' => 'Tanggal lahir wajib diisi untuk memeriksa batas usia.']);
        }
        $birth = CarbonImmutable::parse($birthDate->toDateString(), AppTimezone::name());
        $months = $birth->greaterThan($reference) ? -1 : (int) $birth->diffInMonths($reference);
        $on = $reference->translatedFormat('j F Y');
        $age = $months < 0 ? 'belum lahir' : self::formatAge($months);

        if ($this->min_age_months !== null && $months < $this->min_age_months) {
            throw ValidationException::withMessages(['birth_date' => "Usia calon siswa per {$on} adalah {$age}, sedangkan gelombang ini mensyaratkan usia minimal ".self::formatAge($this->min_age_months).'.']);
        }
        if ($this->max_age_months !== null && $months > $this->max_age_months) {
            throw ValidationException::withMessages(['birth_date' => "Usia calon siswa per {$on} adalah {$age}, melebihi batas usia maksimal ".intdiv($this->max_age_months, 12).' tahun untuk gelombang ini.']);
        }
    }

    public static function formatAge(int $months): string
    {
        $years = intdiv($months, 12);
        $rest = $months % 12;

        return $rest === 0 ? "{$years} tahun" : "{$years} tahun {$rest} bulan";
    }

    public function hasAcademicYearStartedAt(CarbonImmutable $at): bool
    {
        return $at->setTimezone(AppTimezone::name())->toDateString()
            >= $this->academicYear->starts_on->toDateString();
    }

    /**
     * @return HasMany<PpdbApplicant, $this>
     */
    public function applicants(): HasMany
    {
        return $this->hasMany(PpdbApplicant::class);
    }

    /**
     * @return HasMany<PpdbAnnouncement, $this>
     */
    public function announcements(): HasMany
    {
        return $this->hasMany(PpdbAnnouncement::class)->orderByDesc('published_at')->orderByDesc('id');
    }

    /**
     * @return HasMany<PpdbWaveRequirement, $this>
     */
    public function requirementDefinitions(): HasMany
    {
        return $this->hasMany(PpdbWaveRequirement::class)->orderBy('version')->orderBy('position')->orderBy('id');
    }

    /**
     * Status pendaftaran untuk publik (ADR-039). $passed = jumlah keputusan lulus di gelombang ini.
     * Kuota penuh menutup pendaftaran otomatis, meski gelombang masih aktif. Gelombang yang tahun ajarannya
     * sudah mulai, atau gelombang bertahap yang hasilnya sudah diumumkan, tidak lagi menerima pendaftar baru.
     */
    public function publicStatus(int $passed, CarbonImmutable $today): string
    {
        return match (true) {
            ! $this->is_active => self::STATUS_CLOSED,
            $this->opens_on !== null && $today->lt($this->opens_on) => self::STATUS_UPCOMING,
            $this->closes_on !== null && $today->gt($this->closes_on) => self::STATUS_ENDED,
            $this->flow === PpdbFlow::Staged && $this->isAnnounced() => self::STATUS_ENDED,
            $this->hasAcademicYearStartedAt($today) => self::STATUS_ENDED,
            $passed >= $this->quota => self::STATUS_FULL,
            default => self::STATUS_OPEN,
        };
    }

    /**
     * Persyaratan berkas: satu baris `requirements` = satu slot unggah. Baris berakhiran `*` = wajib.
     * Baris berawalan `#` adalah ketentuan info saja (bukan kotak unggah).
     *
     * @return list<array{key: int, label: string, required: bool}>
     */
    public function requirementSlots(): array
    {
        $slots = [];
        foreach (preg_split('/\R/', (string) $this->requirements) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $required = str_ends_with($line, '*');
            $label = trim(mb_substr($required ? rtrim($line, '* ') : $line, 0, 100));
            if ($label !== '' && count($slots) < PpdbApplicantDocument::MAX_FILES) {
                $slots[] = ['key' => count($slots), 'label' => $label, 'required' => $required];
            }
        }

        return $slots;
    }

    /**
     * Ketentuan non-dokumen (baris berawalan `#`) untuk ditampilkan sebagai informasi saja.
     *
     * @return list<string>
     */
    public function requirementNotes(): array
    {
        $notes = [];
        foreach (preg_split('/\R/', (string) $this->requirements) ?: [] as $line) {
            $line = trim($line);
            if (! str_starts_with($line, '#')) {
                continue;
            }
            $text = trim(ltrim($line, '# '));
            if ($text !== '') {
                $notes[] = mb_substr($text, 0, 200);
            }
        }

        return $notes;
    }

    /** @return HasMany<PpdbSelectionSession, $this> */
    public function selectionSessions(): HasMany
    {
        return $this->hasMany(PpdbSelectionSession::class)->orderBy('starts_at')->orderBy('id');
    }

    public function isAnnounced(): bool
    {
        return $this->announced_at !== null;
    }

    public function label(): string
    {
        return "{$this->name} · {$this->academicYear->name}";
    }
}
