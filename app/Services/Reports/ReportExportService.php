<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Unit;
use App\Services\Documents\Letterhead;
use App\Services\Documents\PdfRenderer;
use App\Support\ExcelCell;
use Illuminate\Http\Response;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Ekspor laporan tabel ke PDF (berkop + tanda tangan) dan Excel (kop teks + judul + tabel bergaya).
 * Unit kop: argumen $unit, atau unit aktif di pemilih topbar.
 */
class ReportExportService
{
    public function __construct(
        private readonly Letterhead $letterhead,
        private readonly PdfRenderer $pdf,
    ) {}

    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<string|int|float|null>|null  $footer  baris total (opsional)
     * @param  array<string, string>  $summary  ringkasan "label => nilai" di atas tabel (opsional)
     */
    public function toPdfResponse(
        string $filename,
        string $title,
        string $subtitle,
        array $headers,
        array $rows,
        string $orientation = 'landscape',
        ?array $footer = null,
        array $summary = [],
        ?Unit $unit = null,
        bool $withSignature = true,
    ): Response {
        return $this->pdf->download($filename, 'pdf.report-table', [
            'kop' => $this->letterhead->forUnit($unit),
            'title' => $title,
            'subtitle' => $subtitle,
            'headers' => $headers,
            'rows' => $rows,
            'footer' => $footer,
            'summary' => $summary,
            'numeric' => $this->numericColumns($headers, $rows),
            'withSignature' => $withSignature,
        ], 'a4', $orientation);
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     * @param  string|null  $title  judul lembar; bila null diambil dari nama berkas
     * @param  list<string|int|float|null>|null  $footer
     */
    public function toXlsxResponse(
        string $filename,
        array $headers,
        array $rows,
        ?string $title = null,
        string $subtitle = '',
        ?array $footer = null,
        ?Unit $unit = null,
    ): BinaryFileResponse {
        $title ??= $this->titleFromFilename($filename);
        $columns = max(1, count($headers));
        $lastCol = $columns - 1;

        $options = new Options;
        foreach ($this->columnWidths($headers, $rows) as $i => $width) {
            $options->setColumnWidth($width, $i + 1);
        }

        $kopLines = $this->letterhead->textLines($unit);
        $rowNo = 0;
        $merge = function () use (&$rowNo, $options, $lastCol): void {
            if ($lastCol > 0) {
                $options->mergeCells(0, max(1, $rowNo), $lastCol, max(1, $rowNo));
            }
        };

        $thin = new Border(
            new BorderPart(BorderName::TOP, '9AA5B1', BorderWidth::THIN),
            new BorderPart(BorderName::RIGHT, '9AA5B1', BorderWidth::THIN),
            new BorderPart(BorderName::BOTTOM, '9AA5B1', BorderWidth::THIN),
            new BorderPart(BorderName::LEFT, '9AA5B1', BorderWidth::THIN),
        );
        $center = (new Style)->withCellAlignment(CellAlignment::CENTER);
        $kopFirst = $center->withFontBold(true)->withFontSize(12);
        $kopMain = $center->withFontBold(true)->withFontSize(14)->withFontColor('12372A');
        $kopSmall = $center->withFontSize(9)->withFontColor('3E4C59');
        $titleStyle = $center->withFontBold(true)->withFontSize(13);
        $subStyle = $center->withFontSize(10)->withFontColor('52606D');
        $headStyle = (new Style)->withFontBold(true)->withBackgroundColor('E8F1EC')->withFontColor('12372A')
            ->withCellAlignment(CellAlignment::CENTER)->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->withShouldWrapText(true)->withBorder($thin);
        $cellStyle = (new Style)->withBorder($thin)->withCellVerticalAlignment(CellVerticalAlignment::TOP)->withShouldWrapText(true);
        $footStyle = $cellStyle->withFontBold(true)->withBackgroundColor('EEF2F0');

        $path = tempnam(sys_get_temp_dir(), 'report_').'.xlsx';
        $writer = new Writer($options);
        $writer->openToFile($path);

        $emit = function (array $values, Style $style, bool $merged = false) use ($writer, &$rowNo, $merge, $columns): void {
            $writer->addRow(Row::fromValuesWithStyle(array_pad($values, $merged ? 1 : $columns, ''), $style));
            $rowNo++;
            if ($merged) {
                $merge();
            }
        };

        foreach ($kopLines as $i => $line) {
            $emit([$line], match (true) {
                $i === 0 && count($kopLines) > 1 => $kopFirst,
                $i <= 1 => $kopMain,
                default => $kopSmall,
            }, true);
        }
        if ($kopLines !== []) {
            $emit([''], new Style);
        }
        $emit([mb_strtoupper($title)], $titleStyle, true);
        if ($subtitle !== '') {
            $emit([$subtitle], $subStyle, true);
        }
        $emit([''], new Style);

        $writer->addRow(Row::fromValuesWithStyle($headers, $headStyle));
        $moneyStyle = $cellStyle->withFormat('"Rp "#,##0;-"Rp "#,##0')->withCellAlignment(CellAlignment::RIGHT);
        $styledRow = fn (array $row, Style $base, Style $money): Row => new Row(array_map(
            function (string|int|float|null $cell) use ($base, $money): Cell {
                $rupiah = $this->rupiahValue($cell);

                return $rupiah !== null ? Cell::fromValue($rupiah, $money) : Cell::fromValue($this->excelValue($cell), $base);
            },
            array_values($row),
        ));
        foreach ($rows as $row) {
            $writer->addRow($styledRow($row, $cellStyle, $moneyStyle));
        }
        if ($rows === []) {
            $writer->addRow(Row::fromValuesWithStyle(array_pad(['Tidak ada data untuk filter ini.'], $columns, ''), $cellStyle));
        }
        if ($footer !== null) {
            $writer->addRow($styledRow($footer, $footStyle, $footStyle->withFormat('"Rp "#,##0;-"Rp "#,##0')->withCellAlignment(CellAlignment::RIGHT)));
        }

        $writer->close();

        return response()
            ->download($path, $filename)
            ->deleteFileAfterSend(true);
    }

    /** "Rp 1.250.000" → 1250000 agar bisa dijumlah di Excel. */
    private function rupiahValue(string|int|float|null $cell): ?int
    {
        if (! is_string($cell) || ! preg_match('/^(-)?\s?Rp\s?(-)?([\d.]+)$/u', trim($cell), $m)) {
            return null;
        }
        $value = (int) str_replace('.', '', $m[3]);

        return ($m[1] === '-' || $m[2] === '-') ? -$value : $value;
    }

    private function excelValue(string|int|float|null $cell): string|int|float
    {
        return match (true) {
            is_string($cell) => ExcelCell::neutralize($cell),
            $cell === null => '-',
            default => $cell,
        };
    }

    /**
     * Kolom angka dirata-kanankan di PDF: semua sel terisi berupa angka atau nominal "Rp".
     *
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     * @return array<int, bool>
     */
    private function numericColumns(array $headers, array $rows): array
    {
        $result = [];
        foreach (array_keys($headers) as $i) {
            $seen = false;
            $numeric = true;
            foreach ($rows as $row) {
                $cell = $row[$i] ?? null;
                if ($cell === null || $cell === '' || $cell === '-') {
                    continue;
                }
                $seen = true;
                if (! is_int($cell) && ! is_float($cell) && ! preg_match('/^-?(Rp\s?)?-?[\d.,]+%?$/u', (string) $cell)) {
                    $numeric = false;
                    break;
                }
            }
            // Kolom "No"/"NIS"/kode tetap rata kiri meski berisi angka.
            $header = mb_strtolower($headers[$i]);
            $isIdentifier = in_array($header, ['no', 'no.', 'nis', 'nisn', 'nip', 'kode', 'nomor'], true);
            $result[$i] = $seen && $numeric && ! $isIdentifier;
        }

        return $result;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     * @return list<float>
     */
    private function columnWidths(array $headers, array $rows): array
    {
        $widths = [];
        foreach ($headers as $i => $header) {
            $max = mb_strlen($header);
            foreach (array_slice($rows, 0, 500) as $row) {
                $max = max($max, mb_strlen((string) ($row[$i] ?? '')));
            }
            $widths[] = (float) min(60, max(6, $max + 2));
        }

        return $widths;
    }

    private function titleFromFilename(string $filename): string
    {
        $base = (string) preg_replace('/\.(xlsx|pdf)$/i', '', $filename);
        $base = (string) preg_replace('/[-_]+/', ' ', $base);

        return ucwords(trim((string) preg_replace('/\s\d{4}(\s\d{2}){0,2}.*$/', '', $base)));
    }
}
