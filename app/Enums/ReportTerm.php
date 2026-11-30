<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Jenis rapor dalam satu semester (ADR-043).
 * `mid` = Sumatif Tengah Semester; `final` = Sumatif Akhir Semester (ganjil) / Akhir Tahun (genap).
 */
enum ReportTerm: string
{
    case Mid = 'mid';
    case Final = 'final';

    public function label(?Semester $semester = null): string
    {
        return match ($this) {
            self::Mid => 'Sumatif Tengah Semester',
            self::Final => $semester === Semester::Genap ? 'Sumatif Akhir Tahun' : 'Sumatif Akhir Semester',
        };
    }

    /** Singkatan yang dipakai RDM (STS, SAS, SAT). */
    public function code(?Semester $semester = null): string
    {
        return match ($this) {
            self::Mid => 'STS',
            self::Final => $semester === Semester::Genap ? 'SAT' : 'SAS',
        };
    }
}
