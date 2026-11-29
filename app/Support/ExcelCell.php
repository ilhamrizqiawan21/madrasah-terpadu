<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Pengaman ekspor Excel/CSV dari formula injection. WAJIB dipakai untuk setiap teks
 * buatan pengguna (nama, catatan) yang ditulis ke berkas ekspor.
 */
final class ExcelCell
{
    /**
     * Netralkan awalan rumus Excel (`=`, `+`, `-`, `@`, tab, CR) untuk mencegah formula injection.
     */
    public static function neutralize(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
