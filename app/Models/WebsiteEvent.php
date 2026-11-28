<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Agenda kegiatan sekolah untuk situs publik.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $title
 * @property string $category
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property string|null $time_text
 * @property string|null $location
 * @property string|null $description
 * @property bool $is_published
 * @property-read Unit|null $unit
 */
#[Fillable(['unit_id', 'title', 'category', 'starts_on', 'ends_on', 'time_text', 'location', 'description', 'is_published'])]
class WebsiteEvent extends Model
{
    /** @var array<string, string> */
    public const CATEGORIES = [
        'academic' => 'Akademik & ujian',
        'student' => 'Kegiatan santri',
        'holiday' => 'Hari libur',
        'phbi' => 'Hari besar Islam',
        'meeting' => 'Pertemuan wali',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'is_published' => 'boolean'];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
