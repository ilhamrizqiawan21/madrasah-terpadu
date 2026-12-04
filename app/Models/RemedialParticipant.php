<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RemedialParticipantStatus;
use App\Models\Concerns\BelongsToStudent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Peserta program remedial per percobaan (ADR-051 / T-2101).
 *
 * @property int $id
 * @property int $remedial_program_id
 * @property int $student_id
 * @property string|null $original_score
 * @property string|null $remedial_score
 * @property string|null $applied_score
 * @property int $attempt
 * @property bool|null $mastery_override
 * @property RemedialParticipantStatus $status
 * @property string|null $note
 * @property string|null $guidance_note
 * @property int|null $scored_by
 * @property CarbonImmutable|null $scored_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read RemedialProgram $program
 * @property-read Student $student
 * @property-read User|null $scorer
 */
#[Fillable([
    'remedial_program_id', 'student_id', 'original_score', 'remedial_score',
    'applied_score', 'attempt', 'status', 'note', 'guidance_note', 'scored_by', 'scored_at',
])]
class RemedialParticipant extends Model
{
    use BelongsToStudent;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mastery_override' => 'boolean',
            'original_score' => 'decimal:2',
            'remedial_score' => 'decimal:2',
            'applied_score' => 'decimal:2',
            'attempt' => 'integer',
            'status' => RemedialParticipantStatus::class,
            'scored_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<RemedialProgram, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(RemedialProgram::class, 'remedial_program_id');
    }

    /** @return BelongsTo<User, $this> */
    public function scorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scored_by');
    }
}
