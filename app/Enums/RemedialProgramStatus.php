<?php

declare(strict_types=1);

namespace App\Enums;

enum RemedialProgramStatus: string
{
    case Draft = 'draft';
    case Ongoing = 'berjalan';
    case Completed = 'selesai';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Ongoing => 'Berjalan',
            self::Completed => 'Selesai',
        };
    }
}
