<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Catatan buku tamu sekolah per unit. Ditulis lewat App\Services\Attendance\GuestBookService.
 *
 * @property int $id
 * @property int $unit_id
 * @property CarbonImmutable $visit_date
 * @property string $visitor_name
 * @property string|null $institution
 * @property string|null $phone
 * @property string $purpose
 * @property string|null $meet_with
 * @property string $arrived_at
 * @property string|null $left_at
 * @property string|null $notes
 * @property string|null $photo_path
 * @property int|null $recorded_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Unit $unit
 * @property-read User|null $recordedBy
 */
#[Fillable([
    'unit_id',
    'visit_date',
    'visitor_name',
    'institution',
    'phone',
    'purpose',
    'meet_with',
    'arrived_at',
    'left_at',
    'notes', 'photo_path',
    'recorded_by',
])]
class GuestBookEntry extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visit_date' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
