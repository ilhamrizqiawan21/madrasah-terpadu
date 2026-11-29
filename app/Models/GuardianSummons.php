<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Surat panggilan orang tua/wali yang diterbitkan BK.
 *
 * @property int $id
 * @property int $student_id
 * @property int|null $discipline_followup_id
 * @property string $letter_number
 * @property string $subject
 * @property CarbonImmutable $meeting_at
 * @property string $place
 * @property string|null $note
 * @property int $issued_by
 * @property CarbonImmutable $created_at
 * @property-read Student $student
 * @property-read User $issuer
 */
#[Fillable(['student_id', 'discipline_followup_id', 'letter_number', 'subject', 'meeting_at', 'place', 'note', 'issued_by'])]
class GuardianSummons extends Model
{
    protected $table = 'guardian_summons';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['meeting_at' => 'immutable_datetime'];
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
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
