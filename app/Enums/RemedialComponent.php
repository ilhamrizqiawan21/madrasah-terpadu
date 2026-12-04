<?php

declare(strict_types=1);

namespace App\Enums;

enum RemedialComponent: string
{
    case Scope = 'scope';
    case MidTest = 'mid_test';
    case FinalTest = 'final_test';

    public function label(): string
    {
        return match ($this) {
            self::Scope => 'Lingkup Materi (Sumatif)',
            self::MidTest => 'Tes STS',
            self::FinalTest => 'Tes SAS/SAT',
        };
    }
}
