<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * KKTP dan bobot nilai rapor per penugasan mengajar (ADR-043).
 *
 * @property int $id
 * @property int $teaching_assignment_id
 * @property int $kktp
 * @property int $mid_weight_summative
 * @property int $mid_weight_test
 * @property int $final_weight_summative
 * @property int $final_weight_mid_test
 * @property int $final_weight_final_test
 */
#[Fillable(['teaching_assignment_id', 'kktp', 'mid_weight_summative', 'mid_weight_test', 'final_weight_summative', 'final_weight_mid_test', 'final_weight_final_test'])]
class GradingConfig extends Model
{
    /** Bawaan bila guru belum menyimpan pengaturan. */
    public const array DEFAULTS = [
        'kktp' => 70,
        'mid_weight_summative' => 50,
        'mid_weight_test' => 50,
        'final_weight_summative' => 50,
        'final_weight_mid_test' => 0,
        'final_weight_final_test' => 50,
    ];

    /** @var array<string, int> */
    protected $attributes = self::DEFAULTS;

    protected function casts(): array
    {
        return array_fill_keys(array_keys(self::DEFAULTS), 'integer');
    }

    /**
     * @return BelongsTo<TeachingAssignment, $this>
     */
    public function teachingAssignment(): BelongsTo
    {
        return $this->belongsTo(TeachingAssignment::class);
    }
}
