<?php

namespace Tests\Feature;

use App\Models\AccessLog;
use App\Models\Company;
use App\Models\Contract;
use App\Models\User;
use App\Support\PdfMaker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContractDocumentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
    }

    private function pdfUpload(string $text, string $name = 'contrato.pdf'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, PdfMaker::fromPages(['<p>'.$text.'</p>', '<p>Segunda página del contrato.</p>']));

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    private function upload(User $user, string $text): Contract
    {
        $this->actingAsUser($user);
        $res = $this->post('/api/v1/contracts/upload', ['files' => [$this->pdfUpload($text)]])->assertCreated();

        return Contract::withoutGlobalScopes()->findOrFail($res->json('data.items.0.contract_id'));
    }

    public function test_manual_contract_is_created_with_user_validated_values(): void
    {
        $this->actingAsUser($this->makeUser('agent'));
        $res = $this->postJson('/api/v1/contracts', [
            'fields' => ['contract_type' => 'vivienda', 'start_date' => '01/03/2026', 'end_date' => '2028-02-29', 'rent_amount' => '650.000,00', 'rent_currency' => 'ARS'],
            'parties' => [
                ['role' => 'locador', 'full_name' => 'Ana Ficticia', 'document_type' => 'DNI', 'document_number' => '20.123.456'],
                ['role' => 'locatario', 'full_name' => 'Bruno Inventado', 'document_type' => 'DNI', 'document_number' => '30111222'],
            ],
            'property' => ['address_line' => 'Calle Ficticia 742', 'unit' => '3° B', 'city' => 'Ciudad Ejemplo'],
        ])->assertCreated();

        $res->assertJsonPath('data.status', 'to_validate')
            ->assertJsonPath('data.fields.start_date', '2026-03-01')
            ->assertJsonPath('data.fields.rent_amount', '650000.00')
            ->assertJsonPath('data.parties.0.document_number', '20123456')
            ->assertJsonPath('data.property.label', 'Calle Ficticia 742 – 3° B');
        $this->assertTrue(collect($res->json('data.assertions'))->every(fn ($a) => $a['source'] === 'user' && $a['status'] === 'validated'));
        $this->assertSame('initial', $res->json('data.rent_history.0.reason'));
    }

    public function test_invalid_field_values_return_422(): void
    {
        $this->actingAsUser($this->makeUser('agent'));
        $this->postJson('/api/v1/contracts', ['fields' => ['start_date' => '31/02/2026', 'payment_day' => 40]])
            ->assertStatus(422)->assertJsonValidationErrors(['start_date', 'payment_day']);
    }

    public function test_upload_stores_pdf_privately_and_extracts_text_per_page(): void
    {
        $contract = $this->upload($this->makeUser('agent'), 'CONTRATO DE LOCACION entre partes ficticias para pruebas.');

        $doc = $contract->documents()->first();
        Storage::disk('private')->assertExists($doc->path);
        $this->assertStringStartsWith("contracts/{$contract->company_id}/{$contract->id}/", $doc->path);
        $this->assertSame(2, $doc->pages);
        $this->assertTrue($doc->has_text);
        $this->assertStringContainsString('CONTRATO DE LOCACION', $doc->pagesText()->first()->text);
        $this->assertSame('to_validate', $contract->fresh()->status);
    }

    public function test_scanned_pdf_requires_manual_entry(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, PdfMaker::scanned(['CONTRATO DE LOCACION', 'ESCANEADO']));
        $res = $this->post('/api/v1/contracts/upload', ['files' => [new UploadedFile($path, 'escaneado.pdf', 'application/pdf', null, true)]])->assertCreated();

        $contract = Contract::findOrFail($res->json('data.items.0.contract_id'));
        $this->assertTrue($contract->requires_manual_entry);
        $this->assertTrue($contract->documents()->first()->pagesText()->first()->needs_ocr);
        $this->getJson("/api/v1/upload-batches/{$res->json('data.id')}")->assertJsonPath('data.items.0.state', 'manual');
    }

    public function test_same_pdf_twice_is_detected_by_hash(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $file = $this->pdfUpload('Contrato único para hash.');
        $copy = tempnam(sys_get_temp_dir(), 'pdf');
        copy($file->getRealPath(), $copy);

        $this->post('/api/v1/contracts/upload', ['files' => [$file]])->assertCreated();
        $res = $this->post('/api/v1/contracts/upload', ['files' => [new UploadedFile($copy, 'copia.pdf', 'application/pdf', null, true)]])->assertCreated();

        $res->assertJsonPath('data.items.0.state', 'duplicate');
        $this->assertStringContainsString('ya está cargado en el contrato', $res->json('data.items.0.message'));
        $this->assertSame(1, Contract::count());
    }

    public function test_non_pdf_is_rejected(): void
    {
        $this->actingAsUser($this->makeUser('agent'));
        $this->post('/api/v1/contracts/upload', ['files' => [UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream')]], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_document_download_is_authorized_and_logged(): void
    {
        $owner = $this->makeUser('owner');
        $contract = $this->upload($owner, 'Contrato para descarga.');
        $doc = $contract->documents()->first();

        $this->get("/api/v1/contracts/{$contract->id}/documents/{$doc->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/api/v1/contracts/{$contract->id}/documents/{$doc->id}?download=1")->assertOk();
        $this->assertSame(['view_document', 'download_document'], AccessLog::orderBy('id')->pluck('action')->all());
        $this->assertNotNull(AccessLog::first()->ip_hash);
        $this->assertNotSame('127.0.0.1', AccessLog::first()->ip_hash);

        // Otra empresa no puede verlo.
        $this->actingAsUser($this->makeUser('owner', Company::factory()->create()));
        $this->get("/api/v1/contracts/{$contract->id}/documents/{$doc->id}")->assertNotFound();
        $this->assertSame(2, AccessLog::withoutGlobalScopes()->count());
    }

    public function test_guest_cannot_download(): void
    {
        $contract = $this->upload($this->makeUser('owner'), 'Contrato privado.');
        $doc = $contract->documents()->first();
        app('auth')->forgetGuards();
        $this->getJson("/api/v1/contracts/{$contract->id}/documents/{$doc->id}")->assertUnauthorized();
    }

    public function test_only_owner_deletes_original_pdf_and_data_is_kept(): void
    {
        $company = Company::factory()->create();
        $agent = $this->makeUser('agent', $company);
        $contract = $this->upload($agent, 'Contrato a borrar.');
        $doc = $contract->documents()->first();

        $this->deleteJson("/api/v1/contracts/{$contract->id}/documents/{$doc->id}")->assertForbidden();

        $this->actingAsUser($this->makeUser('owner', $company));
        $this->deleteJson("/api/v1/contracts/{$contract->id}/documents/{$doc->id}")->assertOk();
        Storage::disk('private')->assertMissing($doc->path);
        $this->assertNull($doc->fresh()->path);
        $this->assertNotNull($contract->fresh());
        $this->getJson("/api/v1/contracts/{$contract->id}/documents/{$doc->id}")->assertStatus(410);
    }

    public function test_contracts_are_isolated_and_agents_can_be_limited_to_assigned(): void
    {
        $company = Company::factory()->create(['agents_see_only_assigned' => true]);
        $agent = $this->makeUser('agent', $company);
        $other = $this->makeUser('agent', $company);
        $mine = Contract::factory()->create(['company_id' => $company->id, 'responsible_user_id' => $agent->id]);
        $notMine = Contract::factory()->create(['company_id' => $company->id, 'responsible_user_id' => $other->id]);
        $foreign = Contract::factory()->create();

        $this->actingAsUser($agent);
        $this->getJson('/api/v1/contracts')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->getJson("/api/v1/contracts/{$notMine->id}")->assertForbidden();
        $this->getJson("/api/v1/contracts/{$foreign->id}")->assertNotFound();

        $this->actingAsUser($this->makeUser('owner', $company));
        $this->getJson('/api/v1/contracts')->assertJsonCount(2, 'data');
    }

    public function test_access_log_is_visible_to_owner_only_and_isolated(): void
    {
        $company = Company::factory()->create();
        $owner = $this->makeUser('owner', $company);
        $contract = $this->upload($owner, 'Contrato con registro de accesos.');
        $doc = $contract->documents()->first();
        $this->get("/api/v1/contracts/{$contract->id}/documents/{$doc->id}")->assertOk();

        $this->getJson('/api/v1/access-logs')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'view_document')
            ->assertJsonPath('data.0.contract_id', $contract->id);

        $this->actingAsUser($this->makeUser('agent', $company));
        $this->getJson('/api/v1/access-logs')->assertForbidden();

        $this->actingAsUser($this->makeUser('owner'));
        $this->getJson('/api/v1/access-logs')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_notes_and_termination_with_history(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $contract = Contract::factory()->create(['company_id' => $user->company_id, 'status' => 'active']);

        $this->postJson("/api/v1/contracts/{$contract->id}/notes", ['body' => 'Llamar al inquilino.'])->assertCreated();
        $this->getJson("/api/v1/contracts/{$contract->id}/notes")->assertJsonCount(1, 'data');

        $this->postJson("/api/v1/contracts/{$contract->id}/terminate", ['date' => '2026-05-01', 'reason' => 'Acuerdo de partes'])
            ->assertOk()->assertJsonPath('data.status', 'terminated')
            ->assertJsonPath('data.status_history.0.to', 'terminated');
    }
}
