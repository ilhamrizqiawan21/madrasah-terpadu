<?php

declare(strict_types=1);

namespace App\Enums;

enum SelectionAttendance: string
{
    case Scheduled = 'scheduled';
    case Present = 'present';
    case Absent = 'absent';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Belum dicatat',
            self::Present => 'Hadir',
            self::Absent => 'Tidak hadir',
        };
    }
}
