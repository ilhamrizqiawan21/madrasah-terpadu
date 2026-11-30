<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Jenis slot jam pelajaran (U-16). Hanya `Lesson` yang bisa diisi mapel; sisanya baris keterangan.
 */
enum LessonPeriodKind: string
{
    case Lesson = 'lesson';
    case Break = 'break';
    case Ceremony = 'ceremony';
    case Worship = 'worship';

    public function label(): string
    {
        return match ($this) {
            self::Lesson => 'Pelajaran',
            self::Break => 'Istirahat',
            self::Ceremony => 'Upacara',
            self::Worship => 'Ibadah',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $k): array => ['value' => $k->value, 'label' => $k->label()], self::cases());
    }
}
