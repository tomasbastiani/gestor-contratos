<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Services\DocumentStore;
use App\Services\Extraction\AnthropicExtractor;
use App\Services\Extraction\ExtractorFactory;
use App\Services\Extraction\FakeExtractor;
use App\Services\ExtractionService;
use App\Support\CompanyContext;
use App\Support\PdfMaker;
use App\Support\SampleContracts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Driver anthropic con respuestas simuladas (sin red). */
class AnthropicDriverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        config([
            'contracts.ai.anthropic.api_key' => 'test-key-no-real',
            'contracts.ai.anthropic.model' => 'test-model',
        ]);
    }

    private function contract(string $pdf, bool $aiEnabled = true): Contract
    {
        $user = $this->makeUser('owner');
        $user->company->update(['ai_enabled' => $aiEnabled]);
        $contract = Contract::withoutGlobalScopes()->create(['company_id' => $user->company_id, 'status' => 'draft']);
        $store = app(DocumentStore::class);
        $doc = $store->storeContent($contract, $pdf, 'c.pdf', 'contract', $user->id);
        $store->extractText($doc);

        return $contract->fresh();
    }

    private function fakeResponse(array $json): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'test-model',
            'content' => [['type' => 'text', 'text' => json_encode($json)]],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 1234, 'output_tokens' => 321],
        ])]);
    }

    public function test_factory_uses_fake_when_ai_disabled_or_without_key(): void
    {
        $contract = $this->contract(PdfMaker::fromPages(['<p>texto</p>']), false);
        $this->assertInstanceOf(FakeExtractor::class, app(ExtractorFactory::class)->for($contract->company));

        $contract->company->update(['ai_enabled' => true]);
        $this->assertInstanceOf(AnthropicExtractor::class, app(ExtractorFactory::class)->for($contract->company->fresh()));

        config(['contracts.ai.anthropic.api_key' => null]);
        $this->assertInstanceOf(FakeExtractor::class, app(ExtractorFactory::class)->for($contract->company->fresh()));
    }

    public function test_text_contract_is_sent_with_page_markers_and_json_schema(): void
    {
        $contract = $this->contract(PdfMaker::fromPages([
            '<p>CONTRATO. El plazo de la locación es de doce (12) meses.</p>',
            '<p>El alquiler mensual será de PESOS CIEN MIL ($ 100.000).</p>',
        ]));
        $this->fakeResponse([
            'rent_amount' => ['value' => '100000.00', 'page' => 1, 'quote' => 'El alquiler mensual será de PESOS CIEN MIL ($ 100.000)', 'confidence' => 0.95],
            'duration_months' => ['value' => 12, 'page' => 1, 'quote' => 'doce (12) meses', 'confidence' => 0.9],
            'jurisdiction' => ['value' => 'Ciudad Inventada', 'page' => 2, 'quote' => 'tribunales de Ciudad Inventada', 'confidence' => 0.9],
            'parties' => [],
            'property' => null,
            'warnings' => ['El contrato menciona un anexo que no está en el documento'],
        ]);

        $state = CompanyContext::run($contract->company_id, fn () => app(ExtractionService::class)->run($contract));
        $this->assertSame('ready', $state);

        Http::assertSent(function (Request $r) {
            $body = $r->data();

            return $r->url() === 'https://api.anthropic.com/v1/messages'
                && $r->hasHeader('x-api-key', 'test-key-no-real')
                && $r->hasHeader('anthropic-version')
                && $body['model'] === 'test-model'
                && $body['output_config']['format']['type'] === 'json_schema'
                && str_contains($body['messages'][0]['content'][0]['text'], '--- Página 2 ---');
        });

        $contract->refresh();
        $this->assertSame('anthropic', $contract->extractor_driver);
        $this->assertSame(1234, $contract->ai_tokens_in);
        $this->assertSame(['El contrato menciona un anexo que no está en el documento'], $contract->extraction_warnings);

        $rent = $contract->assertions()->where('field', 'rent_amount')->first();
        $this->assertSame('100000.00', $rent->rawValue());
        $this->assertSame(2, $rent->page_number, 'la página se corrige a donde está la cita');
        $this->assertTrue($rent->quote_verified);
        $this->assertSame('ai', $rent->source);

        $jur = $contract->assertions()->where('field', 'jurisdiction')->first();
        $this->assertFalse($jur->quote_verified, 'cita inexistente');
        $this->assertLessThanOrEqual(0.4, (float) $jur->confidence);
    }

    public function test_scanned_pdf_is_sent_as_document(): void
    {
        $contract = $this->contract(SampleContracts::scannedPdf());
        $this->fakeResponse([
            'rent_amount' => ['value' => '520000', 'page' => 1, 'quote' => 'Alquiler mensual: $ 520.000', 'confidence' => 0.8],
            'parties' => [], 'property' => null, 'warnings' => [],
        ]);

        $state = CompanyContext::run($contract->company_id, fn () => app(ExtractionService::class)->run($contract));
        $this->assertSame('ready', $state);
        Http::assertSent(fn (Request $r) => ($r->data()['messages'][0]['content'][0]['type'] ?? null) === 'document'
            && $r->data()['messages'][0]['content'][0]['source']['media_type'] === 'application/pdf');
        $a = $contract->assertions()->first();
        $this->assertFalse($a->quote_verified, 'en escaneados la cita no se puede verificar');
    }

    public function test_api_error_leaves_contract_for_manual_entry_without_exposing_key(): void
    {
        $contract = $this->contract(PdfMaker::fromPages(['<p>Contrato con texto suficiente para la prueba.</p>']));
        Http::fake(['api.anthropic.com/*' => Http::response(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']], 401)]);

        $state = CompanyContext::run($contract->company_id, fn () => app(ExtractionService::class)->run($contract));
        $this->assertSame('error', $state);
        $this->assertStringContainsString('401', $contract->fresh()->extraction_error);
        $this->assertStringNotContainsString('test-key-no-real', $contract->fresh()->extraction_error);
    }
}
