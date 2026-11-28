<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\StaffAttendancePenalty;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manajemen aturan denda & potongan keterlambatan/ketidakhadiran pegawai.
 */
final class StaffAttendancePenaltyService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{unit_id: int, name: string, kind: string, min_minutes: int, amount: int, is_active: bool, notes: ?string}  $data
     */
    public function save(?StaffAttendancePenalty $penalty, array $data, User $actor): StaffAttendancePenalty
    {
        $duplicate = StaffAttendancePenalty::query()
            ->where('unit_id', $data['unit_id'])
            ->where('name', $data['name'])
            ->when($penalty !== null, fn ($q) => $q->where('id', '!=', $penalty->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'name' => 'Nama aturan potongan sudah ada pada unit ini.',
            ]);
        }

        return DB::transaction(function () use ($penalty, $data, $actor): StaffAttendancePenalty {
            $before = $penalty?->only(array_keys($data));
            $penalty ??= new StaffAttendancePenalty;
            $penalty->fill($data)->save();

            $this->audit->record(
                $before === null ? 'staff_penalty.created' : 'staff_penalty.updated',
                $penalty,
                $before,
                $penalty->only(array_keys($data)),
                $actor->id,
            );

            return $penalty;
        });
    }

    public function delete(StaffAttendancePenalty $penalty, User $actor): void
    {
        DB::transaction(function () use ($penalty, $actor): void {
            $this->audit->record(
                'staff_penalty.deleted',
                $penalty,
                $penalty->only(['unit_id', 'name', 'kind', 'amount']),
                null,
                $actor->id,
            );
            $penalty->delete();
        });
    }
}
