<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prestasi siswa (ADR-036). Poinnya tercatat sebagai BehaviorRecord kategori prestasi.
 *
 * @property int $id
 * @property int $student_id
 * @property int $academic_year_id
 * @property string $title
 * @property string $level SKL|KEC|KAB|PROV|NAS
 * @property string $rank 1|2|3|P
 * @property string|null $organizer
 * @property CarbonImmutable $achieved_on
 * @property string|null $certificate_path
 * @property string|null $note
 * @property int|null $behavior_record_id
 * @property int $recorded_by
 * @property-read Student $student
 * @property-read BehaviorRecord|null $behaviorRecord
 * @property-read User $recorder
 */
#[Fillable(['student_id', 'academic_year_id', 'title', 'level', 'rank', 'organizer', 'achieved_on', 'certificate_path', 'note', 'behavior_record_id', 'recorded_by'])]
class StudentAchievement extends Model
{
    /** @var array<string, string> */
    public const LEVELS = ['SKL' => 'Sekolah', 'KEC' => 'Kecamatan', 'KAB' => 'Kabupaten/Kota', 'PROV' => 'Provinsi', 'NAS' => 'Nasional'];

    /** @var array<int|string, string> */
    public const RANKS = ['1' => 'Juara 1', '2' => 'Juara 2', '3' => 'Juara 3', 'P' => 'Peserta/Harapan'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['achieved_on' => 'immutable_date'];
    }

    public function ruleCode(): string
    {
        return "PRS-{$this->level}-{$this->rank}";
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<BehaviorRecord, $this> */
    public function behaviorRecord(): BelongsTo
    {
        return $this->belongsTo(BehaviorRecord::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
