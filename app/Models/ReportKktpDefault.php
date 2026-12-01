<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * KKTP bawaan per mapel per tingkat (rapor-sts "Nilai KKM"). Dipakai sebagai KKTP awal
 * penugasan dan lingkup materi baru; guru tetap boleh mengubahnya.
 *
 * @property int $id
 * @property int $subject_id
 * @property string $grade
 * @property int $kktp
 * @property int|null $updated_by
 */
#[Fillable(['subject_id', 'grade', 'kktp', 'updated_by'])]
class ReportKktpDefault extends Model
{
    protected function casts(): array
    {
        return ['kktp' => 'integer'];
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
