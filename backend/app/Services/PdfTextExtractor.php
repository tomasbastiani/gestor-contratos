<?php

namespace App\Services;

use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

/**
 * Extrae el texto de un PDF página por página. Las páginas sin texto
 * (escaneadas) se marcan como needs_ocr. No hace OCR.
 */
class PdfTextExtractor
{
    /** Mínimo de caracteres alfanuméricos para considerar que una página tiene texto. */
    private const MIN_CHARS = 20;

    /**
     * @return array{pages: array<int, array{page_number:int, text:string, needs_ocr:bool}>, has_text: bool, error: ?string}
     */
    public function extract(string $absolutePath): array
    {
        try {
            $config = new Config();
            $config->setRetainImageContent(false);
            $config->setHorizontalOffset(' ');
            $parser = new Parser([], $config);
            $pdf = $parser->parseFile($absolutePath);
            $pages = [];
            foreach ($pdf->getPages() as $i => $page) {
                $text = $this->clean($page->getText());
                $pages[] = [
                    'page_number' => $i + 1,
                    'text' => $text,
                    'needs_ocr' => preg_match_all('/[\p{L}\p{N}]/u', $text) < self::MIN_CHARS,
                ];
            }
            if (! $pages) {
                $pages[] = ['page_number' => 1, 'text' => '', 'needs_ocr' => true];
            }
            $hasText = collect($pages)->contains(fn ($p) => ! $p['needs_ocr']);

            return ['pages' => $pages, 'has_text' => $hasText, 'error' => null];
        } catch (\Throwable $e) {
            return ['pages' => [], 'has_text' => false, 'error' => 'No se pudo leer el PDF: '.class_basename($e)];
        }
    }

    private function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\t", "\u{a0}"], ["\n", "\n", ' ', ' '], $text);
        // Quita caracteres de control y colapsa espacios dentro de cada línea.
        $text = preg_replace('/[^\P{C}\n]/u', '', $text) ?? $text;
        $lines = array_map(fn ($l) => trim(preg_replace('/ {2,}/', ' ', $l) ?? $l), explode("\n", $text));
        $text = implode("\n", $lines);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }
}
