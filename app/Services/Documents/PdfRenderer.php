<?php

declare(strict_types=1);

namespace App\Services\Documents;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Http\Response;

/**
 * Satu pintu render PDF: memuat view, ukuran kertas, dan menulis "Halaman X dari Y"
 * di kaki halaman (DomPDF tidak mendukung counter(pages) di CSS).
 */
final class PdfRenderer
{
    /**
     * @param  array<string, mixed>  $data
     * @param  string|array{0: float, 1: float, 2: float, 3: float}  $paper
     */
    public function make(string $view, array $data, string|array $paper = 'a4', string $orientation = 'portrait', bool $pageNumbers = true): DomPdf
    {
        $pdf = Pdf::loadView($view, $data)->setPaper($paper, $orientation);

        if ($pageNumbers) {
            $pdf->render();
            $dompdf = $pdf->getDomPDF();
            $canvas = $dompdf->getCanvas();
            $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
            $size = 7.5;
            $text = 'Halaman {PAGE_NUM} dari {PAGE_COUNT}';
            $width = $dompdf->getFontMetrics()->getTextWidth('Halaman 99 dari 99', $font, $size);
            // Sejajar dengan kaki halaman (.doc-footer) di sisi kanan.
            $canvas->page_text($canvas->get_width() - $width - 40, $canvas->get_height() - 30, $text, $font, $size, [0.48, 0.53, 0.58]);
        }

        return $pdf;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  string|array{0: float, 1: float, 2: float, 3: float}  $paper
     */
    public function download(string $filename, string $view, array $data, string|array $paper = 'a4', string $orientation = 'portrait', bool $pageNumbers = true, bool $inline = false): Response
    {
        $output = $this->make($view, $data, $paper, $orientation, $pageNumbers)->output();

        return response($output, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$filename.'"',
        ]);
    }
}
