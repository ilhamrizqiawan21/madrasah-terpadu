<?php

declare(strict_types=1);

namespace App\Services\Cbt;

use App\Enums\ExamQuestionType;
use DOMDocument;
use DOMElement;
use DOMXPath;
use ZipArchive;

/**
 * Membaca soal dari berkas Word (.docx) berformat sederhana (pengganti "Impor dari Word" aplikasi lama):
 *
 *   1. Teks pertanyaan (boleh beberapa paragraf)
 *   A. pilihan
 *   B. pilihan
 *   Kunci: B
 *
 * Soal tanpa pilihan dianggap essay kertas. Soal berhuruf Arab otomatis ditandai kanan-ke-kiri.
 */
final class WordQuestionParser
{
    /**
     * @return array{questions: list<array{line: int, type: string, body: string, is_rtl: bool, options: list<array{label: string, body: string}>, answer_key: ?array{correct: string}}>, failed: list<array{row: int, error: string}>}
     */
    public function parse(string $path): array
    {
        $paragraphs = $this->paragraphs($path);
        $questions = [];
        $failed = [];
        $current = null;

        foreach ($paragraphs as $i => $text) {
            $line = $i + 1;
            if (preg_match('/^\s*\d{1,3}\s*[.)]\s*(.+)$/u', $text, $m) === 1) {
                if ($current !== null) {
                    $questions[] = $current;
                }
                $current = ['line' => $line, 'body' => trim($m[1]), 'options' => [], 'key' => null];

                continue;
            }
            if ($current === null) {
                continue;
            }
            if (preg_match('/^\s*(kunci|jawaban)\s*(jawaban)?\s*[:=]\s*([A-Da-d])?\s*$/iu', $text, $m) === 1) {
                $current['key'] = isset($m[3]) ? mb_strtoupper($m[3]) : null;

                continue;
            }
            if (preg_match('/^\s*([A-Da-d])\s*[.)]\s*(.+)$/u', $text, $m) === 1) {
                $current['options'][] = ['label' => mb_strtoupper($m[1]), 'body' => trim($m[2])];

                continue;
            }
            // Lanjutan paragraf: sambung ke pilihan terakhir bila sudah ada, selain itu ke pertanyaan.
            if ($current['options'] !== []) {
                $last = array_key_last($current['options']);
                $current['options'][$last]['body'] .= "\n".$text;
            } else {
                $current['body'] .= "\n".$text;
            }
        }
        if ($current !== null) {
            $questions[] = $current;
        }

        $result = [];
        foreach ($questions as $q) {
            $isMcq = count($q['options']) >= 2;
            if ($isMcq && ($q['key'] === null || ! in_array($q['key'], array_column($q['options'], 'label'), true))) {
                $failed[] = ['row' => $q['line'], 'error' => 'Kunci jawaban tidak ada atau tidak cocok dengan pilihan.'];

                continue;
            }
            if (count($q['options']) === 1) {
                $failed[] = ['row' => $q['line'], 'error' => 'Pilihan ganda butuh minimal dua pilihan.'];

                continue;
            }
            $result[] = [
                'line' => $q['line'],
                'type' => $isMcq ? ExamQuestionType::Mcq->value : ExamQuestionType::EssayPaper->value,
                'body' => $q['body'],
                'is_rtl' => preg_match('/\p{Arabic}/u', $q['body']) === 1,
                'options' => $q['options'],
                'answer_key' => $isMcq ? ['correct' => (string) $q['key']] : null,
            ];
        }

        return ['questions' => $result, 'failed' => $failed];
    }

    /**
     * @return list<string> paragraf tidak kosong dari word/document.xml
     */
    private function paragraphs(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return [];
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === false) {
            return [];
        }

        $dom = new DOMDocument;
        if (! @$dom->loadXML($xml, LIBXML_NONET)) {
            return [];
        }
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $out = [];
        $nodes = $xpath->query('//w:body//w:p');
        if ($nodes === false) {
            return [];
        }
        foreach ($nodes as $p) {
            if (! $p instanceof DOMElement) {
                continue;
            }
            $text = '';
            $runs = $xpath->query('.//w:t|.//w:tab', $p);
            foreach ($runs === false ? [] : $runs as $node) {
                if ($node instanceof DOMElement) {
                    $text .= $node->localName === 'tab' ? ' ' : $node->textContent;
                }
            }
            $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
            if ($text !== '') {
                $out[] = $text;
            }
        }

        return $out;
    }
}
