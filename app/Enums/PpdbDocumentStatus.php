<?php

declare(strict_types=1);

namespace App\Enums;

enum PpdbDocumentStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Revision = 'revision';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu verifikasi',
            self::Accepted => 'Diterima',
            self::Revision => 'Perlu perbaikan',
        };
    }
}
