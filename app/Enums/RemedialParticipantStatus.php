<?php

declare(strict_types=1);

namespace App\Enums;

enum RemedialParticipantStatus: string
{
    case Waiting = 'menunggu';
    case Scored = 'dinilai';
    case Absent = 'tidak_hadir';
    case Excluded = 'dikecualikan';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Menunggu',
            self::Scored => 'Dinilai',
            self::Absent => 'Tidak hadir',
            self::Excluded => 'Dikecualikan',
        };
    }
}
