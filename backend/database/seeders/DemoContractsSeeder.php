<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Contract;
use App\Models\User;
use App\Services\AssertionService;
use App\Services\ContractActivator;
use App\Services\DocumentStore;
use App\Services\ExtractionService;
use App\Support\CompanyContext;
use App\Support\SampleContracts;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Los 4 contratos de ejemplo (con PDF), la adenda del contrato 4 y el PDF escaneado.
 * Se procesan con el driver fake. Fechas relativas a hoy.
 */
class DemoContractsSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::where('slug', 'inmobiliaria-austral')->firstOrFail();
        $owner = User::where('email', 'owner@demo.test')->firstOrFail();
        $agent = User::where('email', 'operador@demo.test')->firstOrFail();
        $defs = SampleContracts::definitions(Carbon::today());

        CompanyContext::run($company->id, function () use ($company, $owner, $agent, $defs) {
            $c1 = $this->make($company, $agent, 'vivienda-ipc', SampleContracts::pdf($defs['vivienda-ipc']), 'Contrato vivienda Av. de los Ejemplos.pdf');
            $this->validateAndActivate($c1, $agent);

            $c2 = $this->make($company, $owner, 'comercial-usd', SampleContracts::pdf($defs['comercial-usd']), 'Contrato local comercial 1550.pdf');
            $this->validateAndActivate($c2, $owner);

            // El contrato 3 queda "a validar" para mostrar la pantalla de validación.
            $this->make($company, $agent, 'vivienda-pct', SampleContracts::pdf($defs['vivienda-pct']), 'Contrato vivienda Calle Imaginaria 80.pdf');

            $c4 = $this->make($company, $agent, 'cochera-icl', SampleContracts::pdf($defs['cochera-icl']), 'Contrato cochera 12.pdf');
            $this->validateAndActivate($c4, $agent);

            $add = $this->make($company, $agent, 'cochera-icl-adenda', SampleContracts::addendumPdf($defs['cochera-icl']), 'Adenda cochera 12.pdf', $c4);
            app(AssertionService::class)->validateAll($add, $agent->id);
            // De la adenda solo interesan los cambios: se descartan las partes repetidas.
            $add->assertions()->where('field', 'like', 'parties[%')->update(['status' => 'rejected', 'validated_by' => $agent->id, 'validated_at' => now()]);
            app(ContractActivator::class)->activate($add->fresh(), $agent->id);

            // Eventos anteriores a hoy: se dan por hechos (eran previos al uso del sistema).
            \App\Models\ContractEvent::whereIn('contract_id', [$c1->id, $c2->id, $c4->id])
                ->where('status', 'pending')->whereDate('due_date', '<', now()->toDateString())
                ->update(['status' => 'done', 'done_at' => now(), 'notes' => 'Anterior a la carga en el sistema (datos de demo)']);

            // PDF escaneado: queda en "Requiere carga manual".
            $this->make($company, $owner, 'escaneado', SampleContracts::scannedPdf(), 'Contrato escaneado.pdf');
        });
    }

    private function make(Company $company, User $user, string $key, string $pdf, string $name, ?Contract $parent = null): Contract
    {
        $contract = Contract::create([
            'company_id' => $company->id,
            'status' => 'draft',
            'relation' => $parent ? 'addendum' : 'original',
            'parent_contract_id' => $parent?->id,
            'property_id' => $parent?->property_id,
            'contract_type' => $parent?->contract_type,
            'responsible_user_id' => $user->id,
        ]);
        $contract->statusHistory()->create(['user_id' => $user->id, 'to_status' => 'draft', 'comment' => 'PDF subido (datos de demo)']);
        $store = app(DocumentStore::class);
        $doc = $store->storeContent($contract, $pdf, $name, $parent ? 'addendum' : 'contract', $user->id);
        $store->extractText($doc);
        app(ExtractionService::class)->run($contract->fresh());
        $contract->refresh()->setStatus('to_validate', null, $contract->requires_manual_entry ? 'Documento escaneado: requiere carga manual' : 'Datos extraídos: listos para validar');

        return $contract->fresh();
    }

    private function validateAndActivate(Contract $contract, User $user): void
    {
        app(AssertionService::class)->validateAll($contract, $user->id);
        app(ContractActivator::class)->activate($contract->fresh(), $user->id);
    }
}
