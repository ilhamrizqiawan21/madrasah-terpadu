<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Log mesin absensi biometrik (Absensi > Mesin Sidik Jari).
 * Ditulis lewat App\Services\Attendance\BiometricLogService.
 *
 * @property int $id
 * @property int $unit_id
 * @property string $device_name
 * @property string $device_pin
 * @property string $person_name
 * @property string $person_type
 * @property int|null $user_id
 * @property int|null $student_id
 * @property CarbonImmutable $scanned_at
 * @property string $direction
 * @property string $verify_mode
 * @property string $sync_status
 * @property string|null $raw_payload
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Unit $unit
 * @property-read User|null $user
 * @property-read Student|null $student
 */
#[Fillable([
    'unit_id',
    'device_name',
    'device_pin',
    'person_name',
    'person_type',
    'user_id',
    'student_id',
    'scanned_at',
    'direction',
    'verify_mode',
    'sync_status',
    'raw_payload',
])]
class BiometricLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scanned_at' => 'immutable_datetime',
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
