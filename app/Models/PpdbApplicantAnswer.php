<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jawaban isian ketik persyaratan PPDB per pendaftar (ADR-053 / T-2305).
 *
 * @property int $id
 * @property int $ppdb_applicant_id
 * @property string $requirement_key
 * @property int $requirement_version
 * @property string|null $value
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read PpdbApplicant $applicant
 * @property-read User|null $updater
 */
#[Fillable(['ppdb_applicant_id', 'requirement_key', 'requirement_version', 'value', 'updated_by'])]
class PpdbApplicantAnswer extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requirement_version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PpdbApplicant, $this>
     */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(PpdbApplicant::class, 'ppdb_applicant_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
