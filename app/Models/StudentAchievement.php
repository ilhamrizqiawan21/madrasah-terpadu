<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToStudent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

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
 * @property CarbonImmutable|null $archived_at
 * @property int|null $archived_by
 * @property string|null $archive_reason
 * @property-read User|null $archiver
 */
#[Fillable(['student_id', 'academic_year_id', 'title', 'level', 'rank', 'organizer', 'achieved_on', 'certificate_path', 'note', 'behavior_record_id', 'recorded_by'])]
class StudentAchievement extends Model
{
    use BelongsToStudent;
    use SoftDeletes;

    /** Diarsipkan, bukan dihapus (ADR-061). Query biasa tidak menampilkan yang diarsipkan. */
    public const DELETED_AT = 'archived_at';

    /** @var array<string, string> */
    public const LEVELS = ['SKL' => 'Sekolah', 'KEC' => 'Kecamatan', 'KAB' => 'Kabupaten/Kota', 'PROV' => 'Provinsi', 'NAS' => 'Nasional'];

    /** @var array<int|string, string> */
    public const RANKS = ['1' => 'Juara 1', '2' => 'Juara 2', '3' => 'Juara 3', 'P' => 'Peserta/Harapan'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['achieved_on' => 'immutable_date', 'archived_at' => 'immutable_datetime'];
    }

    public function ruleCode(): string
    {
        return "PRS-{$this->level}-{$this->rank}";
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

    /** @return BelongsTo<User, $this> */
    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }
}
