<?php

namespace Tests\Unit;

use App\Services\QuoteVerifier;
use PHPUnit\Framework\TestCase;

class QuoteVerifierTest extends TestCase
{
    private array $pages = [
        1 => ['text' => "CONTRATO DE LOCACIÓN\nEl plazo se fija en veinticuatro (24) meses.", 'needs_ocr' => false],
        2 => ['text' => "El alquiler se actualizará cada cuatro (4) meses\nconforme el Índice de Precios al Consumidor (IPC).", 'needs_ocr' => false],
    ];

    public function test_exact_quote_is_verified(): void
    {
        $r = (new QuoteVerifier())->verify('veinticuatro (24) meses', 1, $this->pages);
        $this->assertSame(['status' => 'verified', 'page' => 1], $r);
    }

    public function test_quote_with_different_accents_case_and_spaces_is_verified(): void
    {
        $r = (new QuoteVerifier())->verify('SE ACTUALIZARA  cada cuatro (4) meses conforme el indice', 2, $this->pages);
        $this->assertSame('verified', $r['status']);
    }

    public function test_quote_on_other_page_corrects_page(): void
    {
        $r = (new QuoteVerifier())->verify('Índice de Precios al Consumidor', 1, $this->pages);
        $this->assertSame(['status' => 'verified', 'page' => 2], $r);
    }

    public function test_missing_quote_is_not_found(): void
    {
        $r = (new QuoteVerifier())->verify('una cláusula que no existe', 1, $this->pages);
        $this->assertSame('not_found', $r['status']);
    }

    public function test_scanned_page_cannot_be_verified(): void
    {
        $r = (new QuoteVerifier())->verify('algo', 1, [1 => ['text' => '', 'needs_ocr' => true]]);
        $this->assertSame('scanned', $r['status']);
    }
}
