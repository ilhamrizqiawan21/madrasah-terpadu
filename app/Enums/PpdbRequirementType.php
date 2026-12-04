<?php

declare(strict_types=1);

namespace App\Enums;

enum PpdbRequirementType: string
{
    case Text = 'text';
    case File = 'file';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Isian ketik',
            self::File => 'Unggah berkas',
        };
    }
}
