<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Gelombang PPDB per unit dan tahun ajaran (kuota, biaya formulir, syarat berkas).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $academic_year_id
 * @property string $name
 * @property int $quota
 * @property int $form_fee
 * @property string|null $requirements
 * @property bool $is_active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Unit $unit
 * @property-read AcademicYear $academicYear
 */
#[Fillable(['unit_id', 'academic_year_id', 'name', 'quota', 'form_fee', 'requirements', 'is_active'])]
class PpdbWave extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quota' => 'integer', 'form_fee' => 'integer', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<AcademicYear, $this>
     */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /**
     * @return HasMany<PpdbApplicant, $this>
     */
    public function applicants(): HasMany
    {
        return $this->hasMany(PpdbApplicant::class);
    }

    public function label(): string
    {
        return "{$this->name} · {$this->academicYear->name}";
    }
}
