<?php

namespace Tests\Feature;

use App\Models\Contract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsSampleContracts;
use Tests\TestCase;

class ActivationTest extends TestCase
{
    use BuildsSampleContracts, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        // Los contratos de ejemplo se generan con fecha de referencia fija.
        \Carbon\Carbon::setTestNow($this->sampleDate.' 10:00:00');
    }

    protected function tearDown(): void
    {
        \Carbon\Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_cannot_activate_without_validated_critical_fields(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $contract = $this->sampleContract($user, 'vivienda-ipc');

        $this->postJson("/api/v1/contracts/{$contract->id}/activate")
            ->assertStatus(422)->assertJsonValidationErrors('critical');
        $this->assertSame('to_validate', $contract->fresh()->status);
        $this->assertSame(0, $contract->events()->count());
    }

    public function test_validate_all_then_activate(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $contract = $this->sampleContract($user, 'vivienda-ipc');

        $res = $this->postJson("/api/v1/contracts/{$contract->id}/assertions/validate-all")->assertOk();
        $this->assertGreaterThan(15, $res->json('validated'));
        $this->assertSame([], $res->json('data.missing_critical'));
        $this->assertSame('650000.00', $res->json('data.fields.rent_amount'));
        $this->assertCount(3, $res->json('data.parties'));
        $this->assertNotNull($res->json('data.property'));

        $this->postJson("/api/v1/contracts/{$contract->id}/activate")->assertOk()
            ->assertJsonPath('data.status', 'ending_soon')
            ->assertJsonPath('data.rent_history.0.reason', 'initial');
    }

    public function test_suggested_values_do_not_reach_the_contract_until_validated(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $contract = $this->sampleContract($user, 'vivienda-ipc');
        $this->assertNull($contract->end_date);
        $this->assertNull($contract->rent_amount);

        $a = $contract->assertions()->where('field', 'end_date')->first();
        $this->patchJson("/api/v1/assertions/{$a->id}", ['status' => 'corrected', 'value' => '31/12/2027'])
            ->assertOk()->assertJsonPath('data.status', 'corrected')->assertJsonPath('contract.fields.end_date', '2027-12-31');
        $this->assertSame($this->fixture('vivienda-ipc')['fields']['end_date'], $a->fresh()->previous_value['v']);
    }

    public function test_notice_days_can_be_validated_as_not_informed(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $contract = $this->sampleContract($user, 'vivienda-pct'); // sin preaviso
        $this->postJson("/api/v1/contracts/{$contract->id}/assertions/validate-all")->assertOk();

        $res = $this->getJson("/api/v1/contracts/{$contract->id}");
        $this->assertContains('Preaviso (días)', $res->json('data.missing_critical'));

        // "No figura en el contrato": aserción del usuario con valor nulo.
        $this->putJson("/api/v1/contracts/{$contract->id}", ['fields' => ['notice_days' => null]])->assertOk()
            ->assertJsonPath('data.missing_critical', []);
        $this->postJson("/api/v1/contracts/{$contract->id}/activate")->assertOk();
    }

    public function test_critical_fields_are_configurable(): void
    {
        $user = $this->actingAsUser($this->makeUser('owner'));
        $user->company->update(['critical_fields' => ['start_date', 'end_date']]);
        $contract = $this->sampleContract($user, 'vivienda-ipc');
        foreach ($contract->assertions()->whereIn('field', ['start_date', 'end_date'])->get() as $a) {
            $this->patchJson("/api/v1/assertions/{$a->id}", ['status' => 'validated'])->assertOk();
        }
        $this->postJson("/api/v1/contracts/{$contract->id}/activate")->assertOk()->assertJsonPath('data.status', 'ending_soon');
    }

    public function test_rejecting_and_isolation_of_assertions(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $contract = $this->sampleContract($user, 'vivienda-ipc');
        $party = $contract->assertions()->where('field', 'like', 'parties[%')->first();
        $this->patchJson("/api/v1/assertions/{$party->id}", ['status' => 'validated'])->assertOk();
        $this->assertCount(1, $contract->fresh()->parties);
        $this->patchJson("/api/v1/assertions/{$party->id}", ['status' => 'rejected'])->assertOk();
        $this->assertCount(0, $contract->fresh()->parties);

        $this->actingAsUser($this->makeUser('owner'));
        $this->patchJson("/api/v1/assertions/{$party->id}", ['status' => 'validated'])->assertNotFound();
    }

    public function test_addendum_updates_parent_when_applied(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $parent = $this->sampleContract($user, 'cochera-icl');
        $this->postJson("/api/v1/contracts/{$parent->id}/assertions/validate-all");
        $this->postJson("/api/v1/contracts/{$parent->id}/activate")->assertOk();

        $addendum = $this->sampleContract($user, 'cochera-icl', $parent->fresh(), true);
        $this->postJson("/api/v1/contracts/{$addendum->id}/activate")->assertStatus(422);
        foreach ($addendum->assertions()->whereIn('field', ['start_date', 'end_date', 'rent_amount', 'rent_currency'])->get() as $a) {
            $this->patchJson("/api/v1/assertions/{$a->id}", ['status' => 'validated'])->assertOk();
        }
        $this->postJson("/api/v1/contracts/{$addendum->id}/activate")->assertOk();

        $fixture = $this->fixture('cochera-icl-adenda')['fields'];
        $p = $parent->fresh();
        $this->assertSame($fixture['end_date'], $p->end_date->toDateString());
        $this->assertSame('140000.00', $p->rent_amount);
        $last = $p->rentHistory()->get()->last();
        $this->assertSame('addendum', $last->reason);
        $this->assertSame($fixture['start_date'], $last->valid_from->toDateString());
        $this->assertSame('95000.00', $p->rentHistory()->first()->amount);
    }

    public function test_consistency_warnings(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $res = $this->postJson('/api/v1/contracts', [
            'fields' => ['start_date' => '2026-03-01', 'end_date' => '2026-01-01', 'duration_months' => 24, 'rent_amount' => '0', 'adjustment_type' => 'index'],
            'parties' => [
                ['role' => 'locador', 'full_name' => 'Ana Ficticia', 'document_type' => 'DNI', 'document_number' => '20123456'],
                ['role' => 'locatario', 'full_name' => 'Ana Ficticia', 'document_type' => 'DNI', 'document_number' => '20123456'],
            ],
        ])->assertCreated();
        $w = implode(' | ', $res->json('data.warnings'));
        $this->assertStringContainsString('anterior a la fecha de inicio', $w);
        $this->assertStringContainsString('sin frecuencia', str_replace('pero no tiene frecuencia', 'sin frecuencia', $w));
        $this->assertStringContainsString('es 0', $w);
        $this->assertStringContainsString('misma persona', $w);
        $this->assertSame(Contract::class, get_class(Contract::first()));
    }
}
