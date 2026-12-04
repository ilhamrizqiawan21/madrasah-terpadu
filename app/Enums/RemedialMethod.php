<?php

declare(strict_types=1);

namespace App\Enums;

enum RemedialMethod: string
{
    case Assignment = 'tugas';
    case WrittenTest = 'tes_tulis';
    case OralTest = 'lisan';
    case Cbt = 'cbt';
    case Practice = 'praktik';

    public function label(): string
    {
        return match ($this) {
            self::Assignment => 'Tugas',
            self::WrittenTest => 'Tes Tulis',
            self::OralTest => 'Tes Lisan',
            self::Cbt => 'CBT',
            self::Practice => 'Praktik',
        };
    }
}
