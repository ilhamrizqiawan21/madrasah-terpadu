<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Siswa peserta rute antar-jemput.
 *
 * @property int $id
 * @property int $route_id
 * @property int $student_id
 * @property string|null $pickup_point
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read TransportRoute $route
 * @property-read Student $student
 */
#[Fillable(['route_id', 'student_id', 'pickup_point'])]
class TransportRouteStudent extends Model
{
    /**
     * @return BelongsTo<TransportRoute, $this>
     */
    public function route(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class, 'route_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
