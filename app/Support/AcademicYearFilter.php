<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AcademicYear;
use Illuminate\Http\Request;

/**
 * Pilihan tahun ajaran untuk layar arsip (ADR-061): tanpa pilihan = tahun ajaran aktif, dengan
 * `?year=` membuka tahun lain. Pencatatan baru tetap selalu ke tahun ajaran aktif.
 */
final class AcademicYearFilter
{
    /** @return array{0: AcademicYear|null, 1: list<array{value: string, label: string}>} */
    public static function resolve(Request $request): array
    {
        $years = AcademicYear::query()->orderByDesc('starts_on')->orderByDesc('id')->get();
        $requested = $request->integer('year') ?: null;
        $selected = $requested !== null
            ? ($years->firstWhere('id', $requested) ?? abort(404))
            : $years->firstWhere('is_active', true);

        return [$selected, array_values($years->map(fn (AcademicYear $year): array => [
            'value' => (string) $year->id,
            'label' => $year->label().($year->is_active ? ' (aktif)' : ''),
        ])->all())];
    }
}
