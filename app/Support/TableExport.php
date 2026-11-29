<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\Reports\ReportExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ekspor tabel halaman daftar lewat `?export=pdf|excel` (tombol ExportButtons `current`).
 * Baris dihitung lazy agar halaman biasa tidak ikut memuat semua data.
 */
final class TableExport
{
    /**
     * @param  list<string>  $headers
     * @param  callable(): list<list<string|int|float|null>>  $rows
     * @param  array<string, string>  $summary
     * @param  callable(list<list<string|int|float|null>>): (list<string|int|float|null>|null)|null  $footer
     */
    public static function respond(
        Request $request,
        string $title,
        string $subtitle,
        array $headers,
        callable $rows,
        string $orientation = 'landscape',
        array $summary = [],
        ?callable $footer = null,
    ): ?Response {
        $format = $request->query('export');
        if (! in_array($format, ['pdf', 'excel'], true)) {
            return null;
        }

        $data = array_values($rows());
        $totals = $footer !== null ? $footer($data) : null;
        $filename = Str::slug($title).'-'.now('Asia/Makassar')->format('Ymd-His');
        $service = app(ReportExportService::class);

        return $format === 'excel'
            ? $service->toXlsxResponse("{$filename}.xlsx", $headers, $data, $title, $subtitle, $totals)
            : $service->toPdfResponse("{$filename}.pdf", $title, $subtitle, $headers, $data, $orientation, $totals, $summary);
    }

    /**
     * Nomor urut di kolom pertama.
     *
     * @param  iterable<int, list<string|int|float|null>>  $rows
     * @return list<list<string|int|float|null>>
     */
    public static function numbered(iterable $rows): array
    {
        $out = [];
        $i = 1;
        foreach ($rows as $row) {
            $out[] = [$i++, ...$row];
        }

        return $out;
    }
}
