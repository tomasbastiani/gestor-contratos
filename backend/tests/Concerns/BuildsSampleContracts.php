<?php

namespace Tests\Concerns;

use App\Models\Contract;
use App\Models\User;
use App\Services\DocumentStore;
use App\Services\ExtractionService;
use App\Support\CompanyContext;
use App\Support\SampleContracts;
use Carbon\Carbon;

trait BuildsSampleContracts
{
    protected string $sampleDate = '2026-01-15';

    protected function sampleDefinitions(): array
    {
        return SampleContracts::definitions(Carbon::parse($this->sampleDate));
    }

    protected function fixture(string $key): array
    {
        return json_decode(file_get_contents(base_path("tests/Fixtures/contracts/$key.json")), true);
    }

    /** Crea un contrato con el PDF de ejemplo, extrae el texto y corre la extracción fake. */
    protected function sampleContract(User $user, string $key, ?Contract $parent = null, bool $addendum = false): Contract
    {
        $d = $this->sampleDefinitions()[$key];
        $contract = Contract::withoutGlobalScopes()->create([
            'company_id' => $user->company_id,
            'status' => 'draft',
            'relation' => $addendum ? 'addendum' : 'original',
            'parent_contract_id' => $parent?->id,
            'responsible_user_id' => $user->id,
        ]);
        $store = app(DocumentStore::class);
        $pdf = $addendum ? SampleContracts::addendumPdf($d) : SampleContracts::pdf($d);
        $doc = $store->storeContent($contract, $pdf, "$key.pdf", $addendum ? 'addendum' : 'contract', $user->id);
        $store->extractText($doc);
        CompanyContext::run($user->company_id, fn () => app(ExtractionService::class)->run($contract->fresh()));
        $contract->refresh();
        $contract->setStatus('to_validate');

        return $contract->fresh();
    }
}
