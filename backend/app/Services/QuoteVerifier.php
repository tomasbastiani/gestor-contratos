<?php

namespace App\Services;

/**
 * Verifica que una cita exista en el texto del documento.
 * Normaliza (minúsculas, sin tildes, espacios colapsados), busca primero en la
 * página indicada y luego en las demás (corrigiendo la página).
 */
class QuoteVerifier
{
    public const NOT_FOUND = 'not_found';

    public const SCANNED = 'scanned';

    public const VERIFIED = 'verified';

    public static function normalize(string $text): string
    {
        $t = mb_strtolower($text, 'UTF-8');
        $t = strtr($t, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u',
            '“' => '"', '”' => '"', '‘' => "'", '’' => "'", '–' => '-', '—' => '-', "\u{a0}" => ' ',
        ]);
        $t = preg_replace('/\s+/u', ' ', $t) ?? $t;

        return trim($t);
    }

    /**
     * @param  array<int, array{text:string, needs_ocr:bool}>  $pages  número => página
     * @return array{status:string, page:?int}
     */
    public function verify(?string $quote, ?int $page, array $pages): array
    {
        if ($quote === null || trim($quote) === '') {
            return ['status' => self::NOT_FOUND, 'page' => $page];
        }
        $needle = self::normalize($quote);
        if ($page !== null && isset($pages[$page])) {
            if ($pages[$page]['needs_ocr']) {
                return ['status' => self::SCANNED, 'page' => $page];
            }
            if (str_contains(self::normalize($pages[$page]['text']), $needle)) {
                return ['status' => self::VERIFIED, 'page' => $page];
            }
        }
        foreach ($pages as $n => $p) {
            if (! $p['needs_ocr'] && str_contains(self::normalize($p['text']), $needle)) {
                return ['status' => self::VERIFIED, 'page' => $n];
            }
        }
        $allScanned = $pages && collect($pages)->every(fn ($p) => $p['needs_ocr']);

        return ['status' => $allScanned ? self::SCANNED : self::NOT_FOUND, 'page' => $page];
    }
}
