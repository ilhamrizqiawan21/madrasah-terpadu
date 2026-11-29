<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Kategori silabus mata pelajaran (aplikasi lama: Kurikulum Nasional / Muatan Lokal).
 */
enum SubjectCategory: string
{
    case National = 'national';
    case Local = 'local';

    public function label(): string
    {
        return match ($this) {
            self::National => 'Kurikulum nasional',
            self::Local => 'Muatan lokal / khas pesantren',
        };
    }
}
