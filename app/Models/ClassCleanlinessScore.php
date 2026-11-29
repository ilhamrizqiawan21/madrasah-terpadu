<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nilai kebersihan kelas per tanggal (ADR-036). Tiap aspek 0–25, total 0–100.
 *
 * @property int $id
 * @property int $classroom_id
 * @property int $academic_year_id
 * @property CarbonImmutable $scored_on
 * @property int $floor
 * @property int $trash
 * @property int $shelf
 * @property int $arrangement
 * @property int $total
 * @property string|null $note
 * @property int $recorded_by
 * @property-read Classroom $classroom
 */
#[Fillable(['classroom_id', 'academic_year_id', 'scored_on', 'floor', 'trash', 'shelf', 'arrangement', 'total', 'note', 'recorded_by'])]
class ClassCleanlinessScore extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['scored_on' => 'immutable_date'];
    }

    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }
}
