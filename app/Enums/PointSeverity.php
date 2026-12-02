<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Tingkat keparahan pelanggaran adab/tata tertib (ADR-048).
 * Hanya bermakna untuk kategori pelanggaran (`PointCategory::Violation`).
 */
enum PointSeverity: string
{
    case Ringan = 'ringan';
    case Sedang = 'sedang';
    case Berat = 'berat';

    public function label(): string
    {
        return match ($this) {
            self::Ringan => 'Ringan',
            self::Sedang => 'Sedang',
            self::Berat => 'Berat',
        };
    }

    public static function fromInput(string $value): ?self
    {
        return match (mb_strtolower(trim($value))) {
            'ringan' => self::Ringan,
            'sedang' => self::Sedang,
            'berat' => self::Berat,
            default => null,
        };
    }
}
