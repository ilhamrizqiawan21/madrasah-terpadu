<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Jenis tunjangan (ADR-073). `homeroom` diberikan otomatis kepada wali kelas rombel aktif.
 *
 * @property int $id
 * @property int|null $unit_id null = semua unit
 * @property string $name
 * @property int $default_amount
 * @property string $source manual|homeroom
 * @property bool $is_active
 * @property-read Unit|null $unit
 */
#[Fillable(['unit_id', 'name', 'default_amount', 'source', 'is_active'])]
class AllowanceType extends Model
{
    public const string MANUAL = 'manual';

    public const string HOMEROOM = 'homeroom';

    public const array SOURCES = [self::MANUAL => 'Ditugaskan manual', self::HOMEROOM => 'Otomatis wali kelas'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['default_amount' => 'integer', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return HasMany<StaffAllowance, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(StaffAllowance::class);
    }
}
