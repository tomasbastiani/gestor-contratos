<?php

namespace App\Services\Extraction;

/**
 * Entrada de la extracción: texto por página y, opcionalmente, la ruta del PDF
 * (para enviarlo completo cuando está escaneado).
 */
class ExtractionInput
{
    /**
     * @param  array<int, string>  $pages  número de página => texto
     */
    public function __construct(
        public array $pages,
        public bool $scanned = false,
        public ?string $pdfPath = null,
        public string $relation = 'original',
    ) {
    }

    /** Texto con marcadores "--- Página N ---". */
    public function markedText(): string
    {
        $out = [];
        foreach ($this->pages as $n => $text) {
            $out[] = "--- Página $n ---\n".$text;
        }

        return implode("\n\n", $out);
    }
}
