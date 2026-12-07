<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $ppdb_applicant_id
 * @property int $amount
 * @property int|null $entrance_amount
 * @property int|null $spp_fee_type_id
 * @property int $spp_amount
 * @property list<array{name: string, amount: int}>|null $entrance_lines
 * @property CarbonImmutable|null $spp_period
 * @property-read FeeType|null $sppFeeType
 * @property CarbonImmutable $issued_at
 * @property CarbonImmutable $due_at
 * @property CarbonImmutable|null $paid_at
 * @property int|null $cash_entry_id
 * @property int|null $payment_order_id
 * @property int|null $paid_by
 * @property CarbonImmutable|null $late_approved_at
 * @property int|null $late_approved_by
 * @property string|null $late_approval_reason
 * @property CarbonImmutable|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property-read PpdbApplicant $applicant
 * @property-read User|null $voidedBy
 */
#[Fillable(['ppdb_applicant_id', 'amount', 'entrance_amount', 'entrance_lines', 'spp_fee_type_id', 'spp_amount', 'spp_period', 'issued_at', 'due_at'])]
class PpdbEntranceBill extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'entrance_amount' => 'integer',
            'spp_fee_type_id' => 'integer',
            'spp_amount' => 'integer',
            'entrance_lines' => 'array',
            'spp_period' => 'immutable_date', 'issued_at' => 'immutable_datetime',
            'due_at' => 'immutable_datetime', 'paid_at' => 'immutable_datetime',
            'late_approved_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<PpdbApplicant, $this> */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(PpdbApplicant::class, 'ppdb_applicant_id');
    }

    /** @return BelongsTo<User, $this> */
    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('voided_at');
    }

    /** @return BelongsTo<FeeType, $this> */
    public function sppFeeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class, 'spp_fee_type_id');
    }

    public function entranceAmount(): int
    {
        return $this->entrance_amount ?? $this->amount;
    }

    /** @return list<array{label: string, amount: int}> */
    public function lines(): array
    {
        // Tagihan sebelum ADR-059 tidak punya rincian: satu baris uang pangkal.
        $lines = $this->entrance_lines === null
            ? [['label' => 'Uang pangkal', 'amount' => $this->entranceAmount()]]
            : array_map(static fn (array $line): array => ['label' => $line['name'], 'amount' => $line['amount']], $this->entrance_lines);
        if ($this->spp_period !== null) {
            $lines[] = [
                'label' => 'SPP '.$this->spp_period->settings(['locale' => 'id'])->translatedFormat('F Y'),
                'amount' => $this->spp_amount,
            ];
        }

        return $lines;
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function isOverdue(): bool
    {
        return $this->voided_at === null && $this->paid_at === null && CarbonImmutable::now(AppTimezone::name())->gt($this->due_at);
    }
}
