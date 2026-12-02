<?php

namespace App\Services\Extraction;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Driver con la API de Claude (Messages API) por HTTP, usando el cliente de Laravel.
 * - Con texto: se envía el texto por página con marcadores "--- Página N ---".
 * - Escaneado: se envía el PDF completo como documento (base64).
 * La salida se restringe a un JSON Schema (structured outputs).
 * La API key nunca se escribe en logs ni en mensajes de error.
 */
class AnthropicExtractor implements ContractExtractor
{
    public function __construct(private array $config)
    {
    }

    public function name(): string
    {
        return 'anthropic';
    }

    public function version(): string
    {
        return (string) ($this->config['model'] ?? '');
    }

    public function supportsScanned(): bool
    {
        return true;
    }

    public function extract(ExtractionInput $input): ExtractionOutput
    {
        $content = [];
        if ($input->scanned) {
            if (! $input->pdfPath || ! is_file($input->pdfPath)) {
                throw new ExtractionFailed('No se encontró el PDF para enviarlo a la IA.');
            }
            $maxBytes = (int) ($this->config['pdf_max_mb'] ?? 24) * 1024 * 1024;
            if (filesize($input->pdfPath) > $maxBytes) {
                throw new ExtractionFailed('El PDF supera el tamaño máximo que se puede enviar a la IA.');
            }
            if (count($input->pages) > (int) ($this->config['pdf_max_pages'] ?? 600)) {
                throw new ExtractionFailed('El PDF supera la cantidad máxima de páginas que se puede enviar a la IA.');
            }
            $content[] = [
                'type' => 'document',
                'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode((string) file_get_contents($input->pdfPath))],
            ];
            $content[] = ['type' => 'text', 'text' => $this->instructions($input, true)];
        } else {
            $content[] = ['type' => 'text', 'text' => $this->instructions($input, false)."\n\n<contrato>\n".$input->markedText()."\n</contrato>"];
        }

        $body = [
            'model' => $this->config['model'],
            'max_tokens' => (int) ($this->config['max_tokens'] ?? 16000),
            'system' => $this->system(),
            'messages' => [['role' => 'user', 'content' => $content]],
            'output_config' => [
                'effort' => $this->config['effort'] ?? 'medium',
                'format' => ['type' => 'json_schema', 'schema' => ExtractionSchema::jsonSchema()],
            ],
        ];
        $headers = [
            'x-api-key' => (string) $this->config['api_key'],
            'anthropic-version' => (string) ($this->config['version'] ?? '2026-10-21'),
        ];
        if (! empty($this->config['fallbacks'])) {
            $headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
            $body['fallbacks'] = $this->config['fallbacks'];
        }

        try {
            $res = Http::withHeaders($headers)
                ->acceptJson()
                ->timeout((int) ($this->config['timeout'] ?? 300))
                ->retry(3, 2000, fn ($e) => $e instanceof ConnectionException || ($e instanceof RequestException && in_array($e->response->status(), [429, 500, 502, 503, 529], true)))
                ->post(rtrim($this->config['base_url'], '/').'/v1/messages', $body);
        } catch (ConnectionException) {
            throw new ExtractionFailed('No se pudo conectar con la API de IA.');
        } catch (RequestException $e) {
            $res = $e->response;
        }

        if ($res->failed()) {
            $type = $res->json('error.type') ?? 'error';
            throw new ExtractionFailed("La API de IA respondió con error {$res->status()} ($type).");
        }

        $tokensIn = (int) $res->json('usage.input_tokens', 0);
        $tokensOut = (int) $res->json('usage.output_tokens', 0);
        $stop = $res->json('stop_reason');
        if ($stop === 'refusal') {
            throw new ExtractionFailed('La IA no procesó el documento (rechazo del modelo).');
        }
        if ($stop === 'max_tokens') {
            throw new InvalidExtractionOutput('La respuesta de la IA quedó incompleta (límite de tokens).');
        }

        $text = collect($res->json('content', []))
            ->where('type', 'text')
            ->pluck('text')
            ->implode('');
        $decoded = json_decode($text, true);
        if (! is_array($decoded)) {
            throw new InvalidExtractionOutput('La IA no devolvió JSON válido.');
        }

        $out = ExtractionSchema::parse($decoded);
        $out->tokensIn = $tokensIn;
        $out->tokensOut = $tokensOut;

        return $out;
    }

    private function system(): string
    {
        return <<<'TXT'
Sos un asistente que extrae datos de contratos de alquiler de Argentina para una inmobiliaria.
Tu tarea es solo extraer lo que dice el documento: no calcules fechas, ajustes ni montos que no estén escritos, y no des opiniones legales.
Reglas:
- Cada dato lleva la página donde aparece y una cita literal copiada del documento (máximo 400 caracteres), exactamente como está escrita.
- Si un dato no figura en el contrato, devolvé value null y quote null. No inventes.
- Fechas en formato AAAA-MM-DD. Montos como número decimal con punto (ej. "650000.00").
- Si un monto aparece en letras y en números, usá el número y agregá una advertencia si no coinciden.
- Si un valor no está entre las opciones (por ejemplo, un índice desconocido), usá "otro" y poné el texto en el campo *_text correspondiente.
- confidence entre 0 y 1 según qué tan seguro estás del valor.
- En warnings anotá problemas útiles para quien valida (anexos faltantes, cláusulas ambiguas, montos inconsistentes).
TXT;
    }

    private function instructions(ExtractionInput $input, bool $scanned): string
    {
        $what = $input->relation === 'addendum'
            ? 'El documento es una ADENDA de un contrato existente: extraé solo los datos que la adenda modifica (por ejemplo, nueva fecha de fin en end_date, nuevo monto en rent_amount y la fecha desde la que rige en start_date).'
            : 'Extraé los datos del contrato de locación.';
        $where = $scanned
            ? 'El documento adjunto es un PDF escaneado. Indicá el número de página del PDF (empezando en 1).'
            : 'El texto del contrato está entre etiquetas <contrato>, con marcadores "--- Página N ---" al comienzo de cada página.';

        return "$what\n$where\nDevolvé únicamente el JSON con el esquema indicado.";
    }
}
