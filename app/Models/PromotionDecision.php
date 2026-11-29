<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Keputusan wali kelas untuk satu siswa: naik, tinggal kelas, lulus, atau tidak lulus (U-15).
 *
 * @property int $id
 * @property int $student_id
 * @property int $academic_year_id
 * @property int $classroom_id
 * @property string $decision promote|retain|graduate|not_graduate
 * @property string|null $note
 * @property int $decided_by
 * @property CarbonImmutable $decided_at
 * @property-read Student $student
 */
#[Fillable(['student_id', 'academic_year_id', 'classroom_id', 'decision', 'note', 'decided_by', 'decided_at'])]
class PromotionDecision extends Model
{
    public const string PROMOTE = 'promote';

    public const string RETAIN = 'retain';

    public const string GRADUATE = 'graduate';

    public const string NOT_GRADUATE = 'not_graduate';

    public const array LABELS = [
        self::PROMOTE => 'Naik kelas',
        self::RETAIN => 'Tinggal kelas',
        self::GRADUATE => 'Lulus',
        self::NOT_GRADUATE => 'Tidak lulus',
    ];

    /** Keputusan yang wajib disertai catatan. */
    public const array NEEDS_NOTE = [self::RETAIN, self::NOT_GRADUATE];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
