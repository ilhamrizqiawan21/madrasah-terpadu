<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int $ledger_account_id
 * @property int $debit
 * @property int $credit
 * @property string|null $memo
 * @property-read LedgerAccount $account
 */
#[Fillable(['journal_id', 'ledger_account_id', 'debit', 'credit', 'memo'])]
class JournalLine extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['debit' => 'integer', 'credit' => 'integer'];
    }

    /**
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }
}
