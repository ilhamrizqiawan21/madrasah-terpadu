<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Predikat ketercapaian nilai terhadap KKTP (ADR-043, dari rapor-sts).
 */
enum Achievement: string
{
    case NotAchieved = 'not_achieved';
    case Fair = 'fair';
    case Good = 'good';
    case VeryGood = 'very_good';

    public function label(): string
    {
        return match ($this) {
            self::NotAchieved => 'Belum Tercapai',
            self::Fair => 'Cukup',
            self::Good => 'Baik',
            self::VeryGood => 'Sangat Baik',
        };
    }

    /** Kata predikat di kalimat capaian kompetensi gaya RDM. */
    public function descriptorWord(): string
    {
        return match ($this) {
            self::NotAchieved => 'kurang',
            self::Fair => 'cukup baik',
            self::Good => 'baik',
            self::VeryGood => 'sangat baik',
        };
    }
}
