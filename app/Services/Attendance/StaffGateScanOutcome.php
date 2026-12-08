<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\StaffGateScanResult;
use App\Models\StaffAttendance;
use App\Models\User;

/**
 * Hasil akhir pencatatan scan kartu pegawai di gerbang (T-2438, ADR-071).
 */
final readonly class StaffGateScanOutcome
{
    public function __construct(
        public bool $accepted,
        public StaffGateScanResult $result,
        public string $code,
        public string $message,
        public User $staff,
        public ?StaffAttendance $attendance = null,
        public ?string $timeLabel = null,
    ) {}
}
