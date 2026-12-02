<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractEvent;
use App\Notifications\EventAlert;
use App\Services\DocumentStore;
use App\Services\EventGenerator;
use App\Support\PdfMaker;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardSearchTest extends TestCase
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

    private function contractWithText(Company $company, string $text, array $attrs = []): Contract
    {
        $c = Contract::factory()->create(array_merge(['company_id' => $company->id, 'status' => 'active'], $attrs));
        $store = app(DocumentStore::class);
        $doc = $store->storeContent($c, PdfMaker::fromPages(['<p>Primera página.</p>', '<p>'.$text.'</p>']), 'c.pdf', 'contract', null);
        $store->extractText($doc);

        return $c;
    }

    public function test_dashboard_cards_totals_and_isolation(): void
    {
        $a = Company::factory()->create();
        $b = Company::factory()->create();
        $user = $this->actingAsUser($this->makeUser('agent', $a));

        $c1 = Contract::factory()->create(['company_id' => $a->id, 'status' => 'ending_soon', 'end_date' => '2026-03-30', 'rent_amount' => '100000.10', 'rent_currency' => 'ARS']);
        Contract::factory()->create(['company_id' => $a->id, 'status' => 'active', 'end_date' => '2026-05-20', 'rent_amount' => '200000.20', 'rent_currency' => 'ARS']);
        Contract::factory()->create(['company_id' => $a->id, 'status' => 'active', 'end_date' => '2027-05-20', 'rent_amount' => '1500', 'rent_currency' => 'USD']);
        Contract::factory()->create(['company_id' => $a->id, 'status' => 'to_validate']);
        Contract::factory()->create(['company_id' => $b->id, 'status' => 'active', 'end_date' => '2026-03-20', 'rent_amount' => '999']);
        app(EventGenerator::class)->regenerate($c1);

        $res = $this->getJson('/api/v1/dashboard')->assertOk();
        $res->assertJsonPath('data.cards.active', 3)
            ->assertJsonPath('data.cards.ending_30', 1)
            ->assertJsonPath('data.cards.ending_90', 2)
            ->assertJsonPath('data.cards.pending_validation', 1);
        $totals = collect($res->json('data.rent_totals'))->pluck('amount', 'currency');
        $this->assertSame('300000.30', $totals['ARS']);
        $this->assertSame('1500.00', $totals['USD']);
    }

    public function test_full_text_search_is_limited_to_company_with_page_and_snippet(): void
    {
        $a = Company::factory()->create();
        $b = Company::factory()->create();
        $mine = $this->contractWithText($a, 'No se permite la tenencia de mascotas sin autorización.');
        $this->contractWithText($b, 'Otra empresa también menciona mascotas en su contrato.');

        $this->actingAsUser($this->makeUser('agent', $a));
        $res = $this->getJson('/api/v1/search?q=mascotas')->assertOk();
        $this->assertSame(1, $res->json('total'));
        $res->assertJsonPath('data.0.contract_id', $mine->id)
            ->assertJsonPath('data.0.page', 2)
            ->assertJsonPath('data.0.snippet.match', 'mascotas');

        // También en el listado de contratos (filtro q).
        $this->getJson('/api/v1/contracts?q=mascotas')->assertJsonCount(1, 'data');
    }

    public function test_events_listing_update_and_isolation(): void
    {
        $a = Company::factory()->create();
        $user = $this->actingAsUser($this->makeUser('agent', $a));
        $c = Contract::factory()->create(['company_id' => $a->id, 'status' => 'active', 'end_date' => '2026-03-15']);
        app(EventGenerator::class)->regenerate($c);
        $foreign = Contract::factory()->create(['status' => 'active', 'end_date' => '2026-03-15']);
        app(EventGenerator::class)->regenerate($foreign);

        $res = $this->getJson('/api/v1/events?from=2026-03-01&to=2026-03-31&status=pending')->assertOk();
        $this->assertCount(2, $res->json('data')); // fin + depósito, solo de mi empresa
        $id = $res->json('data.0.id');

        $this->patchJson("/api/v1/events/$id", ['status' => 'done', 'notes' => 'Llamé al propietario'])->assertOk()
            ->assertJsonPath('data.status', 'done');

        $foreignEvent = ContractEvent::where('contract_id', $foreign->id)->first();
        $this->patchJson("/api/v1/events/{$foreignEvent->id}", ['status' => 'done'])->assertNotFound();
    }

    public function test_notifications_list_and_mark_read(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $c = Contract::factory()->create(['company_id' => $user->company_id, 'status' => 'active', 'end_date' => '2026-04-09']);
        app(EventGenerator::class)->regenerate($c);
        $user->notify(new EventAlert($c->events()->first(), 30, false));

        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('data.0.data.days_left', 30);
        $this->postJson('/api/v1/notifications/read')->assertOk()->assertJsonPath('unread', 0);
    }
}
