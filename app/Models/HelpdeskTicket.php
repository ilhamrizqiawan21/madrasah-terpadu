<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tiket pengaduan & pusat bantuan internal sekolah.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $ticket_code
 * @property int $reporter_user_id
 * @property string $category
 * @property string $priority
 * @property string $subject
 * @property string $description
 * @property string $status
 * @property string|null $response
 * @property int|null $responded_by
 * @property CarbonImmutable|null $responded_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Unit|null $unit
 * @property-read User $reporter
 * @property-read User|null $responder
 */
#[Fillable([
    'unit_id',
    'ticket_code',
    'reporter_user_id',
    'category',
    'priority',
    'subject',
    'description',
    'status',
    'response',
    'responded_by',
    'responded_at',
])]
class HelpdeskTicket extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'responded_at' => 'immutable_datetime',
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
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }
}
