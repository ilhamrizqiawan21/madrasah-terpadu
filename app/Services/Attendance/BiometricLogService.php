<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\BiometricLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Pencatatan log mesin absensi biometrik (Absensi > Mesin Sidik Jari).
 */
final class BiometricLogService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{
     *     unit_id: int,
     *     device_name: string,
     *     device_pin: string,
     *     person_name: string,
     *     person_type: string,
     *     scanned_at: string,
     *     direction: string,
     *     verify_mode: string,
     *     sync_status: string
     * }  $data
     */
    public function record(array $data, User $actor): BiometricLog
    {
        return DB::transaction(function () use ($data, $actor): BiometricLog {
            $log = BiometricLog::query()->create($data);

            $this->audit->record(
                'biometric_log.created',
                $log,
                null,
                $log->only(['unit_id', 'device_name', 'device_pin', 'person_name', 'scanned_at', 'direction']),
                $actor->id,
            );

            return $log;
        });
    }

    public function updateStatus(BiometricLog $log, string $syncStatus, User $actor): BiometricLog
    {
        return DB::transaction(function () use ($log, $syncStatus, $actor): BiometricLog {
            $before = ['sync_status' => $log->sync_status];
            $log->forceFill(['sync_status' => $syncStatus])->save();

            $this->audit->record(
                'biometric_log.status_updated',
                $log,
                $before,
                ['sync_status' => $syncStatus],
                $actor->id,
            );

            return $log;
        });
    }

    public function delete(BiometricLog $log, User $actor): void
    {
        DB::transaction(function () use ($log, $actor): void {
            $this->audit->record(
                'biometric_log.deleted',
                $log,
                $log->only(['unit_id', 'device_name', 'device_pin', 'scanned_at']),
                null,
                $actor->id,
            );
            $log->delete();
        });
    }
}
