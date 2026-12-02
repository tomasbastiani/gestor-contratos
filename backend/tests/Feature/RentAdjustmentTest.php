<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Services\EventGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RentAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    private function contract($user, array $attrs): Contract
    {
        $c = Contract::factory()->create(array_merge([
            'company_id' => $user->company_id, 'status' => 'active',
            'start_date' => '2026-01-01', 'end_date' => '2027-12-31', 'rent_currency' => 'ARS',
        ], $attrs));
        $c->rentHistory()->create(['amount' => $c->rent_amount, 'currency' => 'ARS', 'valid_from' => '2026-01-01', 'reason' => 'initial']);
        app(EventGenerator::class)->regenerate($c);

        return $c;
    }

    public function test_fixed_pct_is_exact_with_decimals(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $c = $this->contract($user, ['rent_amount' => '123456.78', 'adjustment_type' => 'fixed_pct', 'adjustment_pct' => '8.5', 'adjustment_frequency_months' => 3]);

        // 123456.78 × 1.085 = 133950.6063 → 133950.61
        $this->getJson("/api/v1/contracts/{$c->id}/rent-adjustments/preview")->assertOk()
            ->assertJsonPath('data.new_amount', '133950.61')
            ->assertJsonPath('data.pct_applied', '8.5000');

        // Caso que con float daría error de redondeo: 0.1 + 0.2.
        $c2 = $this->contract($user, ['rent_amount' => '1000.05', 'adjustment_type' => 'fixed_pct', 'adjustment_pct' => '10', 'adjustment_frequency_months' => 3]);
        $this->getJson("/api/v1/contracts/{$c2->id}/rent-adjustments/preview")->assertJsonPath('data.new_amount', '1100.06');
    }

    public function test_index_calculation_with_values_and_published_pct(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $c = $this->contract($user, ['rent_amount' => '650000.00', 'adjustment_type' => 'index', 'adjustment_index' => 'ICL', 'adjustment_frequency_months' => 4]);

        $res = $this->getJson("/api/v1/contracts/{$c->id}/rent-adjustments/preview?index_from=18,5432&index_to=21,1001")->assertOk();
        // 650000 × 21.1001 / 18.5432 = 739627.7341 → 739627.73
        $res->assertJsonPath('data.new_amount', '739627.73')
            ->assertJsonPath('data.reminder', 'Consultá el valor oficial del índice en la fuente correspondiente.');

        $this->getJson("/api/v1/contracts/{$c->id}/rent-adjustments/preview?pct=12,5")->assertJsonPath('data.new_amount', '731250.00');
    }

    public function test_recording_updates_current_amount_history_and_event(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $c = $this->contract($user, ['rent_amount' => '480000.00', 'adjustment_type' => 'fixed_pct', 'adjustment_pct' => '8', 'adjustment_frequency_months' => 3]);
        $event = $c->events()->where('type', 'adjustment_due')->orderBy('due_date')->first();

        $res = $this->postJson("/api/v1/contracts/{$c->id}/rent-adjustments", ['contract_event_id' => $event->id])->assertCreated();
        $res->assertJsonPath('data.rent_amount', '518400.00')
            ->assertJsonPath('data.rent_history.0.reason', 'initial')
            ->assertJsonPath('data.rent_history.0.amount', '480000.00')
            ->assertJsonPath('data.rent_history.1.reason', 'adjustment')
            ->assertJsonPath('data.rent_history.1.valid_from', $event->due_date->toDateString());
        $this->assertSame('done', $event->fresh()->status);

        // Ajuste siguiente sobre el monto vigente: 518400 × 1.08 = 559872.00
        $this->getJson("/api/v1/contracts/{$c->id}/rent-adjustments/preview")->assertJsonPath('data.new_amount', '559872.00');
    }

    public function test_manual_amount_for_other_adjustments(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $c = $this->contract($user, ['rent_amount' => '100000.00', 'adjustment_type' => 'other']);
        $this->postJson("/api/v1/contracts/{$c->id}/rent-adjustments", ['amount' => '115.000,50'])->assertCreated()
            ->assertJsonPath('data.rent_amount', '115000.50');
        $this->postJson("/api/v1/contracts/{$c->id}/rent-adjustments", [])->assertStatus(422);
    }

    public function test_renewal_copies_data_and_marks_parent_renewed_on_activation(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $c = $this->contract($user, ['rent_amount' => '500000.00', 'duration_months' => 24, 'contract_type' => 'vivienda']);
        $res = $this->postJson("/api/v1/contracts/{$c->id}/renew")->assertCreated();
        $renewalId = $res->json('data.id');
        $res->assertJsonPath('data.relation', 'renewal')->assertJsonPath('data.parent.id', $c->id)
            ->assertJsonPath('data.fields.rent_amount', '500000.00');

        $dates = collect($res->json('data.assertions'))->whereIn('field', ['start_date', 'end_date'])->pluck('value', 'field');
        $this->assertSame('2028-01-01', $dates['start_date']);
        $this->assertSame('2029-12-31', $dates['end_date']);

        $user->company->update(['critical_fields' => ['start_date', 'end_date', 'rent_amount', 'rent_currency']]);
        foreach (collect($res->json('data.assertions'))->where('status', 'suggested') as $a) {
            $this->patchJson("/api/v1/assertions/{$a['id']}", ['status' => 'validated'])->assertOk();
        }
        $this->postJson("/api/v1/contracts/$renewalId/activate")->assertOk();
        $this->assertSame('renewed', $c->fresh()->status);
    }
}
