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
 * Catatan konseling BK. Rahasia: hanya BK (counseling.manage) dan kepala (counseling.view).
 *
 * @property int $id
 * @property int $student_id
 * @property int $academic_year_id
 * @property int $counselor_id
 * @property CarbonImmutable $session_date
 * @property string $kind
 * @property string $category
 * @property string $problem
 * @property string $action
 * @property string|null $follow_up
 * @property CarbonImmutable|null $follow_up_on
 * @property string $status open|closed
 * @property-read Student $student
 * @property-read User $counselor
 * @property CarbonImmutable|null $archived_at
 * @property int|null $archived_by
 * @property string|null $archive_reason
 * @property-read User|null $archiver
 */
#[Fillable(['student_id', 'academic_year_id', 'counselor_id', 'session_date', 'kind', 'category', 'problem', 'action', 'follow_up', 'follow_up_on', 'status'])]
class CounselingSession extends Model
{
    use BelongsToStudent;
    use SoftDeletes;

    /** Diarsipkan, bukan dihapus (ADR-061). Query biasa tidak menampilkan yang diarsipkan. */
    public const DELETED_AT = 'archived_at';

    public const array KINDS = [
        'individual' => 'Konseling individu',
        'group' => 'Konseling kelompok',
        'guardian' => 'Pertemuan orang tua',
        'home_visit' => 'Kunjungan rumah',
    ];

    public const array CATEGORIES = [
        'personal' => 'Pribadi',
        'social' => 'Sosial',
        'study' => 'Belajar',
        'career' => 'Karier/lanjut studi',
        'discipline' => 'Kedisiplinan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['session_date' => 'immutable_date', 'follow_up_on' => 'immutable_date', 'archived_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function counselor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counselor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }
}
