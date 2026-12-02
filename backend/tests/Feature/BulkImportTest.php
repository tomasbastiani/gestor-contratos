<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\CsvImport;
use App\Models\Party;
use App\Models\Property;
use App\Support\PdfMaker;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BulkImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Carbon::setTestNow('2026-03-10 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function csv(array $rows): UploadedFile
    {
        $header = 'tipo_contrato;direccion;unidad;ciudad;locador_nombre;locador_doc;locatario_nombre;locatario_doc;fecha_inicio;fecha_fin;monto;moneda;tipo_ajuste;indice;frecuencia_ajuste_meses;preaviso_dias';
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "\u{FEFF}".$header."\r\n".implode("\r\n", $rows)."\r\n");

        return new UploadedFile($path, 'contratos.csv', 'text/csv', null, true);
    }

    public function test_bulk_pdf_upload_reports_each_file(): void
    {
        $this->actingAsUser($this->makeUser('agent'));
        $files = [];
        $paths = [];
        foreach (['uno', 'dos'] as $i => $t) {
            $paths[$i] = tempnam(sys_get_temp_dir(), 'pdf');
            file_put_contents($paths[$i], PdfMaker::fromPages(["<p>Contrato número $t con texto de prueba suficiente.</p>"]));
        }
        $paths[2] = tempnam(sys_get_temp_dir(), 'pdf');
        copy($paths[0], $paths[2]); // el mismo PDF dos veces en el lote
        foreach ($paths as $i => $p) {
            $files[] = new UploadedFile($p, "c$i.pdf", 'application/pdf', null, true);
        }
        $res = $this->post('/api/v1/contracts/upload', ['files' => $files])->assertCreated();
        $id = $res->json('data.id');

        $batch = $this->getJson("/api/v1/upload-batches/$id")->assertOk();
        $states = collect($batch->json('data.items'))->pluck('state')->all();
        $this->assertSame(['ready', 'ready', 'duplicate'], $states);
        $batch->assertJsonPath('data.files_total', 3)->assertJsonPath('data.files_done', 2)
            ->assertJsonPath('data.files_failed', 1)->assertJsonPath('data.status', 'done_with_errors');
        $this->assertSame(2, Contract::count());
    }

    public function test_csv_template_download_is_owner_only(): void
    {
        $this->actingAsUser($this->makeUser('owner'));
        $res = $this->get('/api/v1/csv-imports/template')->assertOk();
        $this->assertStringContainsString('direccion;unidad;ciudad', $res->getContent());

        $this->actingAsUser($this->makeUser('agent'));
        $this->getJson('/api/v1/csv-imports/template')->assertForbidden();
    }

    public function test_csv_preview_shows_errors_per_row_then_apply_and_rollback(): void
    {
        $owner = $this->actingAsUser($this->makeUser('owner'));
        Property::factory()->create(['company_id' => $owner->company_id, 'address_line' => 'Calle Existente 1']);
        $file = $this->csv([
            'vivienda;Calle Uno 100;1° A;Villa Ficción;Ana Ficticia;20.123.456;Bruno Inventado;30.111.222;01/03/2025;28/02/2027;650.000,00;ARS;indice;ICL;6;30',
            'comercial;Calle Dos 200;;Villa Ficción;Carla Ejemplo;22.333.444;Diego Simulado;33.444.555;01/01/2026;31/12/2028;1.800;USD;sin ajuste;;;',
            'vivienda;;;;Sin Dirección;;Nadie;;01/01/2026;31/12/2026;100;ARS;;;;',
            'vivienda;Calle Tres 300;;;X;;Y;;31/02/2026;31/12/2026;100;ARS;;;;',
            'vivienda;Calle Existente 1;;;Eva Prueba;;Fabio Prueba;;01/01/2026;31/12/2025;100;ARS;;;;',
        ]);

        $res = $this->post('/api/v1/csv-imports', ['file' => $file])->assertCreated();
        $res->assertJsonPath('data.status', 'preview')
            ->assertJsonPath('data.rows_total', 5)
            ->assertJsonPath('data.rows_ok', 2)
            ->assertJsonPath('data.rows_error', 3);
        $errors = collect($res->json('data.errors'))->keyBy('row');
        $this->assertStringContainsString('direccion', implode(' ', $errors[4]['errors']));
        $this->assertStringContainsString('Fecha inválida', implode(' ', $errors[5]['errors']));
        $this->assertStringContainsString('anterior a la fecha de inicio', implode(' ', $errors[6]['errors']));
        $this->assertSame(0, Contract::count(), 'la vista previa no crea nada');

        $id = $res->json('data.id');
        $this->postJson("/api/v1/csv-imports/$id/apply")->assertOk()
            ->assertJsonPath('data.status', 'applied')->assertJsonPath('data.created_contracts', 2);

        $c1 = Contract::where('rent_currency', 'ARS')->first();
        $this->assertSame('650000.00', $c1->rent_amount);
        $this->assertSame('ICL', $c1->adjustment_index);
        $this->assertContains($c1->status, ['active', 'ending_soon']);
        $this->assertTrue($c1->assertions->every(fn ($a) => $a->source === 'user' && $a->status === 'validated'));
        $this->assertSame(0, $c1->documents()->count());
        $this->assertGreaterThan(0, $c1->events()->count());

        // No se puede aplicar dos veces.
        $this->postJson("/api/v1/csv-imports/$id/apply")->assertStatus(422);

        $this->postJson("/api/v1/csv-imports/$id/rollback")->assertOk()->assertJsonPath('data.status', 'rolled_back');
        $this->assertSame(0, Contract::count());
        $this->assertSame(1, Property::count(), 'se conserva el inmueble que ya existía');
        $this->assertSame(0, Party::count());
    }

    public function test_csv_imports_are_isolated(): void
    {
        $this->actingAsUser($this->makeUser('owner'));
        $res = $this->post('/api/v1/csv-imports', ['file' => $this->csv([])])->assertCreated();
        $this->actingAsUser($this->makeUser('owner'));
        $this->postJson('/api/v1/csv-imports/'.$res->json('data.id').'/apply')->assertNotFound();
        $this->assertSame(1, CsvImport::withoutGlobalScopes()->count());
    }
}
