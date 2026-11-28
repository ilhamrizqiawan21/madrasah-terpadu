<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu kegiatan RKAS BOS dengan pagu anggaran, dibiayai satu termin.
 *
 * @property int $id
 * @property int $bos_tranche_id
 * @property string|null $code
 * @property string $name
 * @property int $budget
 * @property string|null $notes
 * @property-read BosTranche $tranche
 * @property-read Collection<int, BosExpense> $expenses
 */
#[Fillable(['bos_tranche_id', 'code', 'name', 'budget', 'notes'])]
class BosActivity extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['budget' => 'integer'];
    }

    /**
     * @return BelongsTo<BosTranche, $this>
     */
    public function tranche(): BelongsTo
    {
        return $this->belongsTo(BosTranche::class, 'bos_tranche_id');
    }

    /**
     * @return HasMany<BosExpense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(BosExpense::class);
    }

    public function label(): string
    {
        return $this->code !== null && $this->code !== '' ? "{$this->code} · {$this->name}" : $this->name;
    }
}
