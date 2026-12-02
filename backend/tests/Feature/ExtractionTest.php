<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Services\ContractWriter;
use App\Services\Extraction\ContractExtractor;
use App\Services\Extraction\ExtractionInput;
use App\Services\Extraction\ExtractionOutput;
use App\Services\Extraction\ExtractionSchema;
use App\Services\Extraction\InvalidExtractionOutput;
use App\Services\ExtractionService;
use App\Support\CompanyContext;
use App\Support\PdfMaker;
use App\Support\SampleContracts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsSampleContracts;
use Tests\TestCase;

class ExtractionTest extends TestCase
{
    use BuildsSampleContracts, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
    }

    public static function samples(): array
    {
        return [['vivienda-ipc'], ['comercial-usd'], ['vivienda-pct'], ['cochera-icl']];
    }

    /** @dataProvider samples */
    public function test_fake_driver_extracts_fixture_values_with_verified_quotes(string $key): void
    {
        $user = $this->makeUser('agent');
        $contract = $this->sampleContract($user, $key);
        $fixture = $this->fixture($key);
        $assertions = $contract->assertions;

        foreach ($fixture['fields'] as $field => $expected) {
            $a = $assertions->firstWhere('field', $field);
            if ($expected === null) {
                $this->assertTrue($a === null || $a->rawValue() === null, "$key: $field debería no figurar");

                continue;
            }
            $this->assertNotNull($a, "$key: falta $field");
            $this->assertEquals($expected, $a->rawValue(), "$key: $field");
            $this->assertNotEmpty($a->quote, "$key: $field sin cita");
            $this->assertTrue($a->quote_verified, "$key: cita de $field no verificada");
            $this->assertSame('rule', $a->source);
            $this->assertSame('suggested', $a->status);
        }

        $parties = $assertions->filter(fn ($a) => str_starts_with($a->field, 'parties['))->values();
        $this->assertCount(count($fixture['parties']), $parties, "$key: cantidad de partes");
        foreach ($fixture['parties'] as $i => $p) {
            $v = $parties[$i]->rawValue();
            $this->assertSame($p['role'], $v['role']);
            $this->assertSame($p['full_name'], $v['full_name']);
            $this->assertSame($p['document_type'], $v['document_type']);
            $this->assertSame($p['document_number'], ContractWriter::normalizeDocument($v['document_number']));
            $this->assertTrue($parties[$i]->quote_verified);
        }

        $prop = $assertions->firstWhere('field', 'property');
        $this->assertSame($fixture['property'], array_intersect_key($prop->rawValue(), $fixture['property']));
        $this->assertTrue($prop->quote_verified);
        $this->assertSame('fake', $contract->extractor_driver);
        $this->assertNull($contract->extraction_error);
    }

    public function test_addendum_extracts_changes(): void
    {
        $user = $this->makeUser('agent');
        $parent = $this->sampleContract($user, 'cochera-icl');
        $addendum = $this->sampleContract($user, 'cochera-icl', $parent, true);
        foreach ($this->fixture('cochera-icl-adenda')['fields'] as $field => $expected) {
            $this->assertEquals($expected, $addendum->assertions->firstWhere('field', $field)?->rawValue(), $field);
        }
    }

    public function test_scanned_pdf_requires_manual_entry_with_fake_driver(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, SampleContracts::scannedPdf());
        $res = $this->post('/api/v1/contracts/upload', ['files' => [new UploadedFile($path, 'escaneado.pdf', 'application/pdf', null, true)]]);

        $contract = Contract::findOrFail($res->json('data.items.0.contract_id'));
        $this->assertSame('to_validate', $contract->status);
        $this->assertTrue($contract->requires_manual_entry);
        $this->assertSame(0, $contract->assertions()->count());
        $this->getJson("/api/v1/contracts/{$contract->id}")->assertJsonPath('data.scanned', true);
        $this->getJson("/api/v1/upload-batches/{$res->json('data.id')}")->assertJsonPath('data.items.0.state', 'manual');
    }

    public function test_upload_runs_extraction_end_to_end(): void
    {
        $this->actingAsUser($this->makeUser('agent'));
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, SampleContracts::pdf($this->sampleDefinitions()['vivienda-ipc']));
        $res = $this->post('/api/v1/contracts/upload', ['files' => [new UploadedFile($path, 'c.pdf', 'application/pdf', null, true)]]);

        $id = $res->json('data.items.0.contract_id');
        $this->getJson("/api/v1/upload-batches/{$res->json('data.id')}")->assertJsonPath('data.items.0.state', 'ready');
        $detail = $this->getJson("/api/v1/contracts/$id")->assertOk();
        $this->assertGreaterThan(20, count($detail->json('data.assertions')));
        $this->assertNotEmpty($detail->json('data.missing_critical'));
    }

    public function test_invalid_json_is_retried_once_then_contract_has_error_and_no_suggestions(): void
    {
        $user = $this->makeUser('agent');
        $contract = $this->contractWithText($user, 'Contrato con texto suficiente para la prueba de extracción.');
        $extractor = new class implements ContractExtractor
        {
            public int $calls = 0;

            public function name(): string
            {
                return 'test';
            }

            public function version(): string
            {
                return '1';
            }

            public function supportsScanned(): bool
            {
                return false;
            }

            public function extract(ExtractionInput $input): ExtractionOutput
            {
                $this->calls++;

                return ExtractionSchema::parse(json_decode('["no es un objeto"]', true));
            }
        };

        $state = CompanyContext::run($user->company_id, fn () => app(ExtractionService::class)->run($contract, $extractor));

        $this->assertSame('error', $state);
        $this->assertSame(2, $extractor->calls);
        $contract->refresh();
        $this->assertStringContainsString('inválidos', $contract->extraction_error);
        $this->assertSame(0, $contract->assertions()->count());
    }

    public function test_invalid_json_then_valid_succeeds_on_retry(): void
    {
        $user = $this->makeUser('agent');
        $contract = $this->contractWithText($user, 'El alquiler mensual será de PESOS CIEN MIL ($ 100.000).');
        $extractor = new class implements ContractExtractor
        {
            public int $calls = 0;

            public function name(): string
            {
                return 'test';
            }

            public function version(): string
            {
                return '1';
            }

            public function supportsScanned(): bool
            {
                return false;
            }

            public function extract(ExtractionInput $input): ExtractionOutput
            {
                if (++$this->calls === 1) {
                    throw new InvalidExtractionOutput('roto');
                }

                return ExtractionSchema::parse(['rent_amount' => ['value' => '100000', 'page' => 1, 'quote' => 'PESOS CIEN MIL ($ 100.000)', 'confidence' => 0.9]]);
            }
        };

        $this->assertSame('ready', CompanyContext::run($user->company_id, fn () => app(ExtractionService::class)->run($contract, $extractor)));
        $a = $contract->assertions()->first();
        $this->assertSame('100000.00', $a->rawValue());
        $this->assertTrue($a->quote_verified);
    }

    private function contractWithText($user, string $text): Contract
    {
        $contract = Contract::withoutGlobalScopes()->create(['company_id' => $user->company_id, 'status' => 'draft']);
        $store = app(\App\Services\DocumentStore::class);
        $doc = $store->storeContent($contract, PdfMaker::fromPages(['<p>'.$text.'</p>']), 'x.pdf', 'contract', $user->id);
        $store->extractText($doc);

        return $contract->fresh();
    }
}
