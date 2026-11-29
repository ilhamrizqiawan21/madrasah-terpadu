<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Izin pulang santri asrama (boarding pass).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $student_id
 * @property string $reason
 * @property string $pickup_name
 * @property string|null $pickup_relation
 * @property CarbonImmutable $departure_date
 * @property CarbonImmutable $expected_return_date
 * @property CarbonImmutable|null $returned_at
 * @property string $status
 * @property string|null $notes
 * @property int|null $recorded_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Unit $unit
 * @property-read Student $student
 * @property-read User|null $recorder
 */
#[Fillable([
    'unit_id',
    'student_id',
    'reason',
    'pickup_name',
    'pickup_relation',
    'departure_date',
    'expected_return_date',
    'returned_at',
    'status',
    'notes',
    'recorded_by',
])]
class BoardingPass extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'departure_date' => 'immutable_date',
            'expected_return_date' => 'immutable_date',
            'returned_at' => 'immutable_datetime',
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
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * Kode surat izin untuk dicocokkan petugas gerbang (pengganti token QR aplikasi lama).
     * Bagian akhir berasal dari HMAC kunci aplikasi sehingga tidak bisa ditebak dari nomor urut.
     */
    public function token(): string
    {
        $check = strtoupper(substr(hash_hmac('sha256', 'boarding-pass:'.$this->id, (string) config('app.key')), 0, 4));

        return 'IZN-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT).'-'.$check;
    }
}
