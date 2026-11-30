<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LessonPeriodKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Slot jam pelajaran per unit (jam HH:MM WITA). Ditulis lewat App\Services\Academic\LessonScheduleService.
 *
 * @property int $id
 * @property int $unit_id
 * @property int|null $weekday Null = berlaku tiap hari sekolah; berisi = khusus hari itu (menggantikan jam umum).
 * @property string $name
 * @property string $starts_at
 * @property string $ends_at
 * @property int $sort_order
 * @property LessonPeriodKind $kind
 * @property bool $is_break Turunan dari kind (bukan pelajaran), disimpan untuk kueri lama.
 * @property-read Unit $unit
 */
#[Fillable(['unit_id', 'weekday', 'name', 'starts_at', 'ends_at', 'kind', 'sort_order', 'is_break'])]
class LessonPeriod extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'weekday' => 'integer', 'is_break' => 'boolean', 'kind' => LessonPeriodKind::class];
    }

    protected static function booted(): void
    {
        static::saving(function (self $period): void {
            // Penulis lama yang hanya mengirim is_break tetap didukung.
            $period->kind ??= $period->is_break ? LessonPeriodKind::Break : LessonPeriodKind::Lesson;
            $period->is_break = $period->kind !== LessonPeriodKind::Lesson;
        });
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
