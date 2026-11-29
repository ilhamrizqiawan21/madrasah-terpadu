<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
 */
#[Fillable(['student_id', 'academic_year_id', 'counselor_id', 'session_date', 'kind', 'category', 'problem', 'action', 'follow_up', 'follow_up_on', 'status'])]
class CounselingSession extends Model
{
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
        return ['session_date' => 'immutable_date', 'follow_up_on' => 'immutable_date'];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function counselor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counselor_id');
    }
}
