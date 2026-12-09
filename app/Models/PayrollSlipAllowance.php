<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Salinan satu baris tunjangan pada slip gaji; tidak berubah bila master diubah (ADR-073).
 *
 * @property int $id
 * @property int $payroll_slip_id
 * @property int|null $allowance_type_id
 * @property string $name
 * @property int $amount
 */
#[Fillable(['payroll_slip_id', 'allowance_type_id', 'name', 'amount'])]
class PayrollSlipAllowance extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    /**
     * @return BelongsTo<PayrollSlip, $this>
     */
    public function slip(): BelongsTo
    {
        return $this->belongsTo(PayrollSlip::class, 'payroll_slip_id');
    }
}
