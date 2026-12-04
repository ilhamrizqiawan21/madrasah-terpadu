<?php

declare(strict_types=1);

namespace App\Enums;

enum RemedialCapMode: string
{
    case Unlimited = 'tanpa_batas';
    case Kktp = 'kktp';

    public function label(): string
    {
        return match ($this) {
            self::Unlimited => 'Nilai tertinggi (tanpa batas KKTP)',
            self::Kktp => 'Dibatasi KKTP',
        };
    }
}
