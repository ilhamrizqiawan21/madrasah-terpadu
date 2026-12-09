<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Master tarif honor per JP (ADR-074). "Terapkan" menyalin nominal ke profil pegawai terpilih.
 *
 * @property int $id
 * @property int|null $unit_id null = semua unit
 * @property string|null $employment_status null = semua status ikatan kerja
 * @property string $name
 * @property int $amount
 * @property bool $is_active
 * @property-read Unit|null $unit
 */
#[Fillable(['unit_id', 'employment_status', 'name', 'amount', 'is_active'])]
class JpRate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'integer', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
