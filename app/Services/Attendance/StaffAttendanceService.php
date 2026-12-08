<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Domain\Attendance\AttendanceClassifier;
use App\Enums\AttendanceStatus;
use App\Enums\GateScanResult;
use App\Enums\StaffGateScanResult;
use App\Models\StaffAttendance;
use App\Models\StaffLeaveRequest;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
use App\Support\AttendanceHours;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Layanan presensi harian pegawai, gerbang RFID, pengecekan admin, & pengajuan izin pegawai (T-1601, T-2438).
 */
final class StaffAttendanceService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AttendanceClassifier $classifier,
    ) {}

    /**
     * @param  array{
     *     work_date: string,
     *     status: string,
     *     check_in_time?: string|null,
     *     check_out_time?: string|null,
     *     note?: string|null,
     * }  $data
     */
    public function recordManual(User $actor, User $staff, array $data): StaffAttendance
    {
        $tz = AppTimezone::name();
        $workDate = $data['work_date'];

        $checkIn = isset($data['check_in_time']) && $data['check_in_time'] !== ''
            ? CarbonImmutable::createFromFormat('Y-m-d H:i', "{$workDate} {$data['check_in_time']}", $tz)->utc()
            : null;
        $checkOut = isset($data['check_out_time']) && $data['check_out_time'] !== ''
            ? CarbonImmutable::createFromFormat('Y-m-d H:i', "{$workDate} {$data['check_out_time']}", $tz)->utc()
            : null;

        return DB::transaction(function () use ($actor, $staff, $data, $workDate, $checkIn, $checkOut): StaffAttendance {
            $attendance = StaffAttendance::query()
                ->where('user_id', $staff->id)
                ->whereDate('work_date', $workDate)
                ->lockForUpdate()
                ->first();

            $isNew = $attendance === null;
            if ($attendance === null) {
                $attendance = new StaffAttendance([
                    'user_id' => $staff->id,
                    'work_date' => $workDate,
                ]);
            }

            $attendance->forceFill([
                'status' => $data['status'],
                'source' => (! $isNew && $attendance->source === 'gate') ? 'gate' : 'manual',
                'check_in_at' => $checkIn,
                'check_out_at' => $checkOut,
                'note' => isset($data['note']) && trim($data['note']) !== '' ? trim($data['note']) : null,
                'verified_at' => now(),
                'verified_by' => $actor->id,
            ])->save();

            $this->audit->record(
                $isNew ? 'staff_attendance.created' : 'staff_attendance.updated',
                $attendance,
                null,
                [
                    'user_id' => $staff->id,
                    'work_date' => $workDate,
                    'status' => $attendance->status,
                    'source' => $attendance->source,
                    'verified' => true,
                ],
                $actor->id,
            );

            return $attendance;
        });
    }

    /**
     * Mencatat scan kartu RFID pegawai dari gerbang sesuai aturan jam unit / bawaan (ADR-071 butir 5).
     */
    public function recordFromGate(User $staff, CarbonImmutable $at, ?User $actor = null): StaffGateScanOutcome
    {
        $scannedAt = $at->setTimezone(AttendanceClassifier::BUSINESS_TIMEZONE);
        $workDate = $scannedAt->toDateString();
        $timeLabel = $scannedAt->format('H.i');
        $duplicateWindow = (int) config('sekolah.attendance.duplicate_scan_window_seconds', 120);

        return DB::transaction(function () use ($staff, $actor, $scannedAt, $workDate, $timeLabel, $duplicateWindow): StaffGateScanOutcome {
            /** @var User|null $lockedStaff */
            $lockedStaff = User::query()
                ->withTrashed()
                ->whereKey($staff->id)
                ->lockForUpdate()
                ->first();

            if ($lockedStaff === null || $lockedStaff->trashed() || ! $lockedStaff->is_active) {
                $message = $lockedStaff !== null && $lockedStaff->trashed()
                    ? "Akun pegawai {$lockedStaff->name} sudah dihapus. Presensi tidak dicatat."
                    : "Akun pegawai {$staff->name} tidak aktif. Presensi tidak dicatat.";

                return new StaffGateScanOutcome(
                    accepted: false,
                    result: StaffGateScanResult::InactiveStaff,
                    code: StaffGateScanResult::InactiveStaff->value,
                    message: $message,
                    staff: $lockedStaff ?? $staff,
                    timeLabel: $timeLabel,
                );
            }

            $profile = StaffProfile::query()
                ->with('unit')
                ->where('user_id', $staff->id)
                ->first();

            $unitSettings = is_array($profile?->unit?->attendance_settings) ? $profile->unit->attendance_settings : [];
            $unitSchedule = AttendanceHours::forDate($unitSettings, $scannedAt);

            /** @var StaffAttendance|null $attendance */
            $attendance = StaffAttendance::query()
                ->where('user_id', $staff->id)
                ->whereDate('work_date', $workDate)
                ->lockForUpdate()
                ->first();

            if ($attendance !== null && in_array($attendance->status, ['leave', 'sick', 'absent'], true)) {
                $statusLabel = match ($attendance->status) {
                    'leave' => 'izin',
                    'sick' => 'sakit',
                    default => 'alpa',
                };

                return new StaffGateScanOutcome(
                    accepted: false,
                    result: StaffGateScanResult::BlockedByAdminStatus,
                    code: StaffGateScanResult::BlockedByAdminStatus->value,
                    message: "Presensi {$staff->name} hari ini sudah tercatat {$statusLabel} oleh admin dan tidak ditimpa.",
                    staff: $staff,
                    attendance: $attendance,
                    timeLabel: $timeLabel,
                );
            }

            $hasCheckedInToday = $attendance !== null && ($attendance->check_in_at !== null || in_array($attendance->status, ['present', 'late'], true));
            $hasCheckedOutToday = $attendance !== null && $attendance->check_out_at !== null;
            $lastScanAt = $attendance !== null
                ? ($attendance->check_out_at ?? $attendance->check_in_at)
                : null;

            $classification = $this->classifier->classify(
                scannedAt: $scannedAt,
                unitSchedule: $unitSchedule,
                lastScanAt: $lastScanAt,
                hasCheckedInToday: $hasCheckedInToday,
                hasCheckedOutToday: $hasCheckedOutToday,
                duplicateWindowSeconds: $duplicateWindow,
                isHoliday: false,
            );

            $result = match ($classification->result) {
                GateScanResult::OnTime => StaffGateScanResult::OnTime,
                GateScanResult::Late => StaffGateScanResult::Late,
                GateScanResult::CheckOut => StaffGateScanResult::CheckOut,
                GateScanResult::Duplicate => StaffGateScanResult::Duplicate,
                default => StaffGateScanResult::OutsideHours,
            };

            if ($classification->shouldUpdateAttendanceDay) {
                if ($classification->isCheckIn) {
                    $attendance = StaffAttendance::query()->create([
                        'user_id' => $staff->id,
                        'work_date' => $workDate,
                        'check_in_at' => $scannedAt,
                        'check_out_at' => null,
                        'status' => $classification->dayStatus === AttendanceStatus::Late ? 'late' : 'present',
                        'source' => 'gate',
                        'verified_at' => null,
                        'verified_by' => null,
                    ]);
                } elseif ($classification->isCheckOut && $attendance !== null) {
                    $attendance->forceFill([
                        'check_out_at' => $scannedAt,
                        'source' => 'gate',
                        'verified_at' => null,
                        'verified_by' => null,
                    ])->save();
                }

                if ($attendance !== null) {
                    $this->audit->record(
                        action: 'staff_attendance.gate',
                        subject: $attendance,
                        after: [
                            'user_id' => $staff->id,
                            'work_date' => $workDate,
                            'status' => $attendance->status,
                            'event' => $result->value,
                        ],
                        userId: $actor?->id,
                    );
                }
            }

            return new StaffGateScanOutcome(
                accepted: $classification->shouldUpdateAttendanceDay,
                result: $result,
                code: $result->value,
                message: $result->label(),
                staff: $staff,
                attendance: $attendance,
                timeLabel: $timeLabel,
            );
        });
    }

    /**
     * Menandai satu atau banyak baris presensi pegawai sebagai sudah dicek oleh admin (ADR-071 butir 6).
     *
     * @param  array<int, int|string>  $ids
     */
    public function verify(array $ids, User $actor): int
    {
        $uniqueIds = array_values(array_unique(array_filter(
            array_map(static fn (int|string $id): int => (int) $id, $ids),
            static fn (int $id): bool => $id > 0,
        )));

        if ($uniqueIds === []) {
            return 0;
        }

        return DB::transaction(function () use ($uniqueIds, $actor): int {
            $rows = StaffAttendance::query()
                ->whereIn('id', $uniqueIds)
                ->whereNull('verified_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($rows->isEmpty()) {
                return 0;
            }

            /** @var list<int> $verifiedIds */
            $verifiedIds = $rows->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();

            $updated = StaffAttendance::query()
                ->whereIn('id', $verifiedIds)
                ->whereNull('verified_at')
                ->update([
                    'verified_at' => now(),
                    'verified_by' => $actor->id,
                ]);

            if ($updated > 0) {
                /** @var StaffAttendance|null $singleRow */
                $singleRow = $rows->count() === 1 ? $rows->first() : null;

                $this->audit->record(
                    action: 'staff_attendance.verified',
                    subject: $singleRow ?? StaffAttendance::class,
                    after: [
                        'ids' => $verifiedIds,
                        'count' => $updated,
                    ],
                    userId: $actor->id,
                );
            }

            return $updated;
        });
    }

    /**
     * @param  array{type: string, starts_on: string, ends_on: string, reason: string}  $data
     */
    public function submitLeave(User $staff, array $data): StaffLeaveRequest
    {
        return DB::transaction(function () use ($staff, $data): StaffLeaveRequest {
            $leave = StaffLeaveRequest::query()->create([
                'user_id' => $staff->id,
                'type' => $data['type'],
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'],
                'reason' => trim($data['reason']),
                'status' => 'pending',
            ]);

            $this->audit->record('staff_leave.submitted', $leave, null, [
                'type' => $leave->type,
                'starts_on' => $leave->starts_on->toDateString(),
                'ends_on' => $leave->ends_on->toDateString(),
            ], $staff->id);

            return $leave;
        });
    }

    public function decideLeave(User $decider, StaffLeaveRequest $leave, string $decision): StaffLeaveRequest
    {
        return DB::transaction(function () use ($decider, $leave, $decision): StaffLeaveRequest {
            /** @var StaffLeaveRequest $locked */
            $locked = StaffLeaveRequest::query()->whereKey($leave->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages([
                    'decision' => 'Pengajuan izin ini sudah diputuskan sebelumnya.',
                ]);
            }

            $locked->forceFill([
                'status' => $decision,
                'decided_by' => $decider->id,
                'decided_at' => now(),
            ])->save();

            if ($decision === 'approved') {
                $mappedStatus = $locked->type === 'sick' ? 'sick' : 'leave';
                $cursor = $locked->starts_on;
                while ($cursor->lte($locked->ends_on)) {
                    StaffAttendance::query()->firstOrCreate(
                        [
                            'user_id' => $locked->user_id,
                            'work_date' => $cursor->toDateString(),
                        ],
                        [
                            'status' => $mappedStatus,
                            'source' => 'manual',
                            'note' => "Izin disetujui ({$locked->type})",
                            'verified_at' => now(),
                            'verified_by' => $decider->id,
                        ],
                    );
                    $cursor = $cursor->addDay();
                }
            }

            $this->audit->record('staff_leave.decided', $locked, null, [
                'decision' => $decision,
                'user_id' => $locked->user_id,
            ], $decider->id);

            return $locked;
        });
    }
}
