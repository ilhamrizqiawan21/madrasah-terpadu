<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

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
}
