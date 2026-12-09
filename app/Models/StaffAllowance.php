<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penugasan tunjangan ke pegawai dengan masa berlaku; diakhiri lewat ends_on, tidak dihapus (ADR-073).
 *
 * @property int $id
 * @property int $allowance_type_id
 * @property int $staff_profile_id
 * @property int|null $amount null = nominal bawaan jenis
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property int|null $assigned_by
 * @property-read AllowanceType $type
 * @property-read StaffProfile $staff
 */
#[Fillable(['allowance_type_id', 'staff_profile_id', 'amount', 'starts_on', 'ends_on', 'assigned_by'])]
class StaffAllowance extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'integer', 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
    }

    /**
     * @return BelongsTo<AllowanceType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(AllowanceType::class, 'allowance_type_id');
    }

    /**
     * @return BelongsTo<StaffProfile, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'staff_profile_id');
    }

    public function effectiveAmount(): int
    {
        return $this->amount ?? $this->type->default_amount;
    }
}
