<?php

declare(strict_types=1);

namespace App\Enums;

enum PpdbFlow: string
{
    case Legacy = 'legacy';
    case Staged = 'staged';

    public function label(): string
    {
        return match ($this) {
            self::Legacy => 'Alur sebelumnya',
            self::Staged => 'Alur bertahap',
        };
    }
}
