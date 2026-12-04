<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $ppdb_applicant_id
 * @property int $amount
 * @property CarbonImmutable $issued_at
 * @property CarbonImmutable $due_at
 * @property CarbonImmutable|null $paid_at
 * @property int|null $cash_entry_id
 * @property int|null $payment_order_id
 * @property int|null $paid_by
 * @property CarbonImmutable|null $late_approved_at
 * @property int|null $late_approved_by
 * @property string|null $late_approval_reason
 * @property-read PpdbApplicant $applicant
 */
#[Fillable(['ppdb_applicant_id', 'amount', 'issued_at', 'due_at'])]
class PpdbEntranceBill extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'integer', 'issued_at' => 'immutable_datetime',
            'due_at' => 'immutable_datetime', 'paid_at' => 'immutable_datetime',
            'late_approved_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<PpdbApplicant, $this> */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(PpdbApplicant::class, 'ppdb_applicant_id');
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    public function isOverdue(): bool
    {
        return $this->paid_at === null && CarbonImmutable::now(AppTimezone::name())->gt($this->due_at);
    }
}
