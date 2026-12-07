<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Sifat perulangan jenis tagihan (T-601).
 */
enum FeeRecurrence: string
{
    case Monthly = 'monthly';
    case Once = 'once';
    case Yearly = 'yearly';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => 'Bulanan',
            self::Once => 'Sekali',
            self::Yearly => 'Tahunan',
        };
    }

    /**
     * Sekali dan Tahunan ditagih satu kali per tahun ajaran aktif (periode = awal tahun ajaran);
     * hanya Bulanan yang memakai rentang bulan.
     */
    public function usesAcademicYearPeriod(): bool
    {
        return $this !== self::Monthly;
    }
}
