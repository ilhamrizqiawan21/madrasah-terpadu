<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu belanja Dana BOS untuk satu kegiatan RKAS (baris BKU BOS / SPJ). Uangnya entri keluar di Buku Kas Umum.
 *
 * @property int $id
 * @property int $bos_activity_id
 * @property CarbonImmutable $spent_date
 * @property int $amount
 * @property string $cash_box
 * @property string|null $reference_no
 * @property string|null $vendor
 * @property string $description
 * @property int $cash_entry_id
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int $recorded_by
 * @property-read BosActivity $activity
 * @property-read User $recorder
 */
#[Fillable([
    'bos_activity_id', 'spent_date', 'amount', 'cash_box', 'reference_no', 'vendor', 'description',
    'cash_entry_id', 'cancelled_at', 'cancel_reason', 'recorded_by',
])]
class BosExpense extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['spent_date' => 'immutable_date', 'cancelled_at' => 'immutable_datetime', 'amount' => 'integer'];
    }

    /**
     * @return BelongsTo<BosActivity, $this>
     */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(BosActivity::class, 'bos_activity_id');
    }

    public function cashEntry(): CashEntry
    {
        return CashEntry::query()->findOrFail($this->cash_entry_id);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
