<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Akun pembukuan berpasangan per unit (ADR-037). Jenis menentukan sisi saldo normal.
 *
 * @property int $id
 * @property int $unit_id
 * @property string $code
 * @property string $name
 * @property string $type asset|liability|equity|income|expense
 * @property string|null $system_key
 * @property bool $is_active
 * @property-read Unit $unit
 */
#[Fillable(['unit_id', 'code', 'name', 'type', 'system_key', 'is_active'])]
class LedgerAccount extends Model
{
    public const array TYPES = [
        'asset' => 'Aset',
        'liability' => 'Kewajiban',
        'equity' => 'Ekuitas',
        'income' => 'Pendapatan',
        'expense' => 'Beban',
    ];

    /** Jenis dengan saldo normal di sisi debit. */
    public const array DEBIT_NORMAL = ['asset', 'expense'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function isDebitNormal(): bool
    {
        return in_array($this->type, self::DEBIT_NORMAL, true);
    }

    public function label(): string
    {
        return $this->code.' · '.$this->name;
    }
}
