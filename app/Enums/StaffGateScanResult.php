<?php

declare(strict_types=1);

namespace App\Enums;

enum StaffGateScanResult: string
{
    case OnTime = 'on_time';
    case Late = 'late';
    case CheckOut = 'check_out';
    case Duplicate = 'duplicate';
    case OutsideHours = 'outside_hours';
    case BlockedByAdminStatus = 'blocked_by_admin_status';
    case InactiveStaff = 'inactive_staff';

    public function label(): string
    {
        return match ($this) {
            self::OnTime => 'Masuk tepat waktu',
            self::Late => 'Masuk terlambat',
            self::CheckOut => 'Pulang',
            self::Duplicate => 'Sudah tercatat',
            self::OutsideHours => 'Di luar jam presensi',
            self::BlockedByAdminStatus => 'Sudah tercatat oleh admin',
            self::InactiveStaff => 'Akun pegawai nonaktif',
        };
    }
}
