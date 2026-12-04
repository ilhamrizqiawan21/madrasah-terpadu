<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PpdbDocumentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Berkas persyaratan PPDB yang diunggah dari formulir online (ADR-040). Ditulis hanya lewat PpdbService.
 *
 * @property int $id
 * @property int $ppdb_applicant_id
 * @property string|null $requirement nama persyaratan yang dipenuhi (baris syarat gelombang)
 * @property string|null $requirement_key kunci stabil persyaratan terstruktur (ADR-053 / T-2305)
 * @property string $original_name
 * @property string $path disk "local" (privat)
 * @property string $mime_type
 * @property int $size bita
 * @property PpdbDocumentStatus $status
 * @property string|null $review_note
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read PpdbApplicant $applicant
 * @property-read User|null $reviewer
 */
#[Fillable(['ppdb_applicant_id', 'requirement', 'requirement_key', 'original_name', 'path', 'mime_type', 'size', 'status', 'review_note', 'reviewed_by', 'reviewed_at'])]
class PpdbApplicantDocument extends Model
{
    public const MAX_FILES = 10;

    /** Batas per berkas dalam KB (aturan validasi `max`). */
    public const MAX_KB = 5120;

    public const MIMES = ['pdf', 'jpg', 'jpeg', 'png'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'status' => PpdbDocumentStatus::class,
            'reviewed_at' => 'immutable_datetime',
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
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
