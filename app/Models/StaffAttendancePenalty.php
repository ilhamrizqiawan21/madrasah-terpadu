<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Aturan denda & potongan presensi pegawai per unit (Absensi > Denda & Potongan).
 * Ditulis lewat App\Services\Attendance\StaffAttendancePenaltyService.
 *
 * @property int $id
 * @property int $unit_id
 * @property string $name
 * @property string $kind
 * @property int $min_minutes
 * @property int $amount
 * @property bool $is_active
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Unit $unit
 */
#[Fillable(['unit_id', 'name', 'kind', 'min_minutes', 'amount', 'is_active', 'notes'])]
class StaffAttendancePenalty extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_minutes' => 'integer',
            'amount' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
