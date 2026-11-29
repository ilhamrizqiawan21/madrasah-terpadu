<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Pemetaan satu pos kas ke satu akun pembukuan (ADR-037). Tanpa baris = akun bawaan.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $cash_account_id
 * @property int $ledger_account_id
 */
#[Fillable(['unit_id', 'cash_account_id', 'ledger_account_id'])]
class LedgerMapping extends Model {}
