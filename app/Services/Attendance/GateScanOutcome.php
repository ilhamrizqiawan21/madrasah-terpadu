<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\GateScanResult;
use App\Enums\StaffGateScanResult;
use App\Models\AttendanceDay;
use App\Models\GateScan;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\User;

/**
 * Hasil akhir satu tap kartu di gerbang yang dikembalikan ke layar kios
 * (nama siswa/pegawai, status, pesan). Dibuat oleh GateScanService::scan().
 */
final readonly class GateScanOutcome
{
    public function __construct(
        public bool $accepted,
        public string $code,
        public string $message,
        public ?Student $student = null,
        public ?GateScan $scan = null,
        public ?AttendanceDay $attendanceDay = null,
        public ?GateScanResult $result = null,
        public ?string $timeLabel = null,
        public ?User $staff = null,
        public ?StaffAttendance $staffAttendance = null,
        public ?StaffGateScanResult $staffResult = null,
    ) {}
}
