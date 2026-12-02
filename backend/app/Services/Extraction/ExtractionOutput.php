<?php

namespace App\Services\Extraction;

/**
 * Resultado validado de una extracción.
 *
 * fields:   field => {value, page, quote, confidence}
 * parties:  [{role, full_name, document_type, document_number, kind, page, quote, confidence}]
 * property: {address_line, unit, city, province, page, quote, confidence} | null
 */
class ExtractionOutput
{
    public function __construct(
        public array $fields = [],
        public array $parties = [],
        public ?array $property = null,
        public array $warnings = [],
        public int $tokensIn = 0,
        public int $tokensOut = 0,
    ) {
    }
}
