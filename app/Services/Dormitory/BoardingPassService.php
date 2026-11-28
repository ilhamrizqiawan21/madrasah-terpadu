<?php

declare(strict_types=1);

namespace App\Services\Dormitory;

use App\Models\BoardingPass;
use App\Models\Student;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penulis tunggal izin pulang santri asrama.
 */
final class BoardingPassService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{
     *     student_id: int,
     *     reason: string,
     *     pickup_name: string,
     *     pickup_relation?: string|null,
     *     departure_date: string,
     *     expected_return_date: string,
     *     notes?: string|null,
     * }  $data
     */
    public function create(array $data, User $actor): BoardingPass
    {
        return DB::transaction(function () use ($data, $actor): BoardingPass {
            $student = Student::query()->findOrFail($data['student_id']);

            $hasActive = BoardingPass::query()
                ->where('student_id', $student->id)
                ->where('status', 'out')
                ->exists();

            if ($hasActive) {
                throw ValidationException::withMessages([
                    'student_id' => 'Santri ini masih memiliki izin pulang aktif yang belum kembali.',
                ]);
            }

            $pass = BoardingPass::query()->create([
                'unit_id' => $student->unit_id,
                'student_id' => $student->id,
                'reason' => trim($data['reason']),
                'pickup_name' => trim($data['pickup_name']),
                'pickup_relation' => isset($data['pickup_relation']) && trim($data['pickup_relation']) !== ''
                    ? trim($data['pickup_relation'])
                    : null,
                'departure_date' => $data['departure_date'],
                'expected_return_date' => $data['expected_return_date'],
                'status' => 'out',
                'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
                'recorded_by' => $actor->id,
            ]);

            $this->auditLogger->record(
                action: 'created',
                subject: $pass,
                after: ['student_id' => $pass->student_id, 'departure_date' => $data['departure_date']],
                userId: $actor->id,
            );

            return $pass;
        });
    }

    public function markReturned(BoardingPass $pass, User $actor): BoardingPass
    {
        return DB::transaction(function () use ($pass, $actor): BoardingPass {
            $locked = BoardingPass::query()->whereKey($pass->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'out') {
                throw ValidationException::withMessages([
                    'status' => 'Hanya izin yang berstatus sedang pulang yang dapat ditandai kembali.',
                ]);
            }

            $locked->forceFill([
                'status' => 'returned',
                'returned_at' => CarbonImmutable::now(),
            ])->save();

            $this->auditLogger->record(
                action: 'returned',
                subject: $locked,
                before: ['status' => 'out'],
                after: ['status' => 'returned'],
                userId: $actor->id,
            );

            return $locked;
        });
    }

    public function cancel(BoardingPass $pass, User $actor): BoardingPass
    {
        return DB::transaction(function () use ($pass, $actor): BoardingPass {
            $locked = BoardingPass::query()->whereKey($pass->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'out') {
                throw ValidationException::withMessages([
                    'status' => 'Hanya izin yang berstatus sedang pulang yang dapat dibatalkan.',
                ]);
            }

            $locked->forceFill(['status' => 'cancelled'])->save();

            $this->auditLogger->record(
                action: 'cancelled',
                subject: $locked,
                before: ['status' => 'out'],
                after: ['status' => 'cancelled'],
                userId: $actor->id,
            );

            return $locked;
        });
    }
}
