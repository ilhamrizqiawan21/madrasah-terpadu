<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Unit;
use App\Services\Accounting\CashFlowStatementService;
use App\Services\Documents\Letterhead;
use App\Services\Documents\PdfRenderer;
use App\Support\ExcelCell;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

/**
 * Berkas PDF dan Excel Laporan Arus Kas dengan susunan contoh klien (ADR-086).
 *
 * @phpstan-import-type Section from CashFlowStatementService
 *
 * @phpstan-type StatementRow array{kind: 'section'|'line'|'subtotal'|'plain'|'total', no: int|null, label: string, amount: int|null}
 */
final class CashFlowStatementExport
{
    public function __construct(
        private readonly Letterhead $letterhead,
        private readonly PdfRenderer $pdf,
    ) {}

    /**
     * @param  list<Section>  $sections
     */
    public function respond(string $format, ?Unit $unit, array $sections, int $opening, string $periodTitle, string $column, bool $yearly): Response
    {
        $kop = $this->letterhead->forUnit($unit);
        if ($unit === null) {
            $kop = [...$kop, 'line2' => 'Semua Unit', 'unit_name' => 'Semua Unit', 'signer_title' => 'Ketua Yayasan', 'signer_name' => null];
        }
        $rows = self::rows($sections, $opening, $yearly);
        $file = 'arus-kas-'.($unit === null ? 'semua-unit' : mb_strtolower($unit->code)).'-'.now('Asia/Makassar')->format('Ymd-His');

        if ($format === 'pdf') {
            return $this->pdf->download("{$file}.pdf", 'pdf.cash-flow-statement', [
                'kop' => $kop, 'title' => 'Laporan Arus Kas', 'compact' => true, 'periodTitle' => $periodTitle, 'column' => $column, 'rows' => $rows,
            ], 'a4', 'portrait');
        }

        return $this->xlsx("{$file}.xlsx", $kop, $rows, $periodTitle, $column);
    }

    /**
     * @param  list<Section>  $sections
     * @return list<StatementRow>
     */
    public static function rows(array $sections, int $opening, bool $yearly): array
    {
        $rows = [];
        $net = 0;
        foreach ($sections as $s) {
            $activity = str_replace('Arus kas dari ', '', $s['title']);
            $prefix = match ($s['key']) {
                'operating' => 'A',
                'investing' => 'B',
                'financing' => 'C',
                default => throw new \InvalidArgumentException('Unknown cash flow section: '.$s['key']),
            };
            $rows[] = ['kind' => 'section', 'no' => null, 'label' => $prefix.'. '.mb_strtoupper($s['title']), 'amount' => null];
            foreach ($s['receipts'] as $n => $line) {
                $rows[] = ['kind' => 'line', 'no' => $n + 1, 'label' => $line['name'], 'amount' => $line['amount']];
            }
            if ($s['key'] === 'operating') {
                $rows[] = ['kind' => 'subtotal', 'no' => null, 'label' => 'Jumlah penerimaan operasi', 'amount' => $s['receipts_total']];
            }
            $offset = $s['key'] === 'operating' ? 0 : count($s['receipts']);
            foreach ($s['payments'] as $n => $line) {
                $rows[] = ['kind' => 'line', 'no' => $offset + $n + 1, 'label' => $line['name'], 'amount' => -$line['amount']];
            }
            if ($s['key'] === 'operating') {
                $rows[] = ['kind' => 'subtotal', 'no' => null, 'label' => 'Jumlah pengeluaran operasi', 'amount' => -$s['payments_total']];
            }
            $rows[] = ['kind' => 'subtotal', 'no' => null, 'label' => "Kas neto dari {$activity}", 'amount' => $s['net']];
            $net += $s['net'];
        }
        $span = $yearly ? 'tahun' : 'periode';
        $rows[] = ['kind' => 'section', 'no' => null, 'label' => 'D. KENAIKAN / PENURUNAN KAS', 'amount' => null];
        $rows[] = ['kind' => 'subtotal', 'no' => null, 'label' => 'Kenaikan/(penurunan) kas dan setara kas', 'amount' => $net];
        $rows[] = ['kind' => 'plain', 'no' => null, 'label' => "Saldo kas dan setara kas awal {$span}", 'amount' => $opening];
        $rows[] = ['kind' => 'total', 'no' => null, 'label' => mb_strtoupper("Saldo kas dan setara kas akhir {$span}"), 'amount' => $opening + $net];

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $kop
     * @param  list<StatementRow>  $rows
     */
    private function xlsx(string $filename, array $kop, array $rows, string $periodTitle, string $column): Response
    {
        $options = new Options;
        $options->setColumnWidth(6, 1);
        $options->setColumnWidth(58, 2);
        $options->setColumnWidth(24, 3);

        $path = tempnam(sys_get_temp_dir(), 'arus_kas_').'.xlsx';
        $writer = new Writer($options);
        $writer->openToFile($path);
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Laporan Arus Kas');
        $sheet->setSheetView((new SheetView)->withFreezeRow(7));

        $base = (new Style)->withFontName('Arial')->withFontSize(10);
        $center = $base->withCellAlignment(CellAlignment::CENTER);
        $rowNo = 0;
        $merged = function (string $text, Style $style) use ($writer, $options, &$rowNo): void {
            $writer->addRow(Row::fromValuesWithStyle([$text, '', ''], $style));
            $rowNo++;
            $options->mergeCells(0, $rowNo, 2, $rowNo);
        };
        $merged(ExcelCell::neutralize(mb_strtoupper($kop['line1'].' / '.$kop['line2'])), $center->withFontBold(true)->withFontSize(14)->withFontColor('1E5C3A'));
        $merged('LAPORAN ARUS KAS', $center->withFontBold(true)->withFontSize(15));
        $merged($periodTitle, $center->withFontItalic(true)->withFontSize(11));
        $merged('(Dalam Rupiah)', $center->withFontSize(9)->withFontColor('666666'));
        $merged('', $base);

        $head = $center->withFontBold(true)->withFontSize(11)->withFontColor('FFFFFF')->withBackgroundColor('1E5C3A');
        $writer->addRow(Row::fromValuesWithStyle(['No', 'Keterangan', $column], $head));

        $line = new Border(new BorderPart(BorderName::BOTTOM, 'B7CFC1', BorderWidth::THIN));
        $end = new Border(new BorderPart(BorderName::BOTTOM, '1E5C3A', BorderWidth::MEDIUM));
        $green = $base->withFontBold(true)->withFontColor('1E5C3A');
        $styles = [
            'section' => $green->withFontSize(11)->withBackgroundColor('DCEEE3')->withBorder($line),
            'line' => $base->withBorder($line),
            'subtotal' => $green->withBackgroundColor('EDF7F1')->withBorder($line),
            'plain' => $base->withFontBold(true)->withBorder($line),
            'total' => $green->withBackgroundColor('EDF7F1')->withBorder($end),
        ];
        foreach ($rows as $r) {
            $style = $styles[$r['kind']];
            $cells = $r['kind'] === 'section'
                ? [Cell::fromValue($r['label'], $style), Cell::fromValue('', $style), Cell::fromValue('', $style)]
                : [
                    Cell::fromValue($r['no'] ?? '', $style),
                    Cell::fromValue(ExcelCell::neutralize($r['label']), $style),
                    Cell::fromValue($r['amount'] ?? 0, $style->withFormat('#,##0;(#,##0);"-"')->withCellAlignment(CellAlignment::RIGHT)),
                ];
            $writer->addRow(new Row($cells));
        }

        $bold = $center->withFontBold(true);
        foreach ([['', '', ''], ['', '', ''], ['', 'Mengetahui,', ''], ['', $kop['signer_title'], 'Bendahara'], ['', '', ''], ['', '', ''], ['', '', '']] as $values) {
            $writer->addRow(Row::fromValuesWithStyle($values, $bold));
        }
        $blank = '(......................................)';
        $writer->addRow(Row::fromValuesWithStyle(['', ExcelCell::neutralize((string) ($kop['signer_name'] ?: $blank)), $blank], $center));
        $writer->close();

        return response()->download($path, $filename)->deleteFileAfterSend(true);
    }
}
