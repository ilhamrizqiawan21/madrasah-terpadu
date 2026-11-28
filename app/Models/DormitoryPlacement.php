<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Penempatan siswa pada kamar asrama (T-1606). Ditulis lewat App\Services\Dormitory\DormitoryService.
 *
 * @property int $id
 * @property int $dormitory_room_id
 * @property int $student_id
 * @property CarbonImmutable $placed_on
 * @property CarbonImmutable|null $left_on
 * @property string|null $notes
 * @property int|null $placed_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read DormitoryRoom $room
 * @property-read Student $student
 * @property-read User|null $placedBy
 */
#[Fillable(['dormitory_room_id', 'student_id', 'placed_on', 'left_on', 'notes', 'placed_by'])]
class DormitoryPlacement extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'placed_on' => 'immutable_date',
            'left_on' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<DormitoryRoom, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(DormitoryRoom::class, 'dormitory_room_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function placedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by');
    }
}
