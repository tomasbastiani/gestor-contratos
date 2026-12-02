<?php

namespace App\Services\Extraction;

/**
 * Extrae datos de un contrato. La IA (o las reglas) solo extraen: no calculan
 * fechas, ajustes ni montos. Cada dato trae página y cita literal.
 */
interface ContractExtractor
{
    public function name(): string;

    public function version(): string;

    /**
     * @throws InvalidExtractionOutput si la salida no es JSON válido según el esquema
     * @throws ExtractionFailed si el proveedor falla o el documento no se puede procesar
     */
    public function extract(ExtractionInput $input): ExtractionOutput;

    /** ¿Puede procesar documentos sin texto (escaneados)? */
    public function supportsScanned(): bool;
}
