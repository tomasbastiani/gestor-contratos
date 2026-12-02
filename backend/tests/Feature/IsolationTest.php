<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Party;
use App\Models\Property;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_properties_and_parties_are_isolated_between_companies(): void
    {
        $a = Company::factory()->create();
        $b = Company::factory()->create();
        $propA = Property::factory()->create(['company_id' => $a->id]);
        $propB = Property::factory()->create(['company_id' => $b->id]);
        $partyB = Party::factory()->create(['company_id' => $b->id]);

        $this->actingAsUser($this->makeUser('agent', $a));

        $this->getJson('/api/v1/properties')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $propA->id);
        $this->getJson("/api/v1/properties/{$propB->id}")->assertNotFound();
        $this->putJson("/api/v1/properties/{$propB->id}", ['address_line' => 'X'])->assertNotFound();
        $this->deleteJson("/api/v1/properties/{$propB->id}")->assertNotFound();
        $this->getJson('/api/v1/parties')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/parties/{$partyB->id}")->assertNotFound();
        $this->getJson("/api/v1/parties/{$partyB->id}/contracts")->assertNotFound();
    }

    public function test_created_records_belong_to_user_company(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        $this->postJson('/api/v1/properties', ['type' => 'vivienda', 'address_line' => 'Calle Falsa 123', 'company_id' => 999])
            ->assertCreated();
        $this->assertSame($user->company_id, Property::withoutGlobalScopes()->first()->company_id);
    }

    public function test_party_document_is_unique_per_company(): void
    {
        $a = Company::factory()->create();
        $b = Company::factory()->create();
        Party::factory()->create(['company_id' => $b->id, 'document_type' => 'DNI', 'document_number' => '30111222']);

        $this->actingAsUser($this->makeUser('agent', $a));
        $payload = ['kind' => 'person', 'full_name' => 'Ana Ficticia', 'document_type' => 'DNI', 'document_number' => '30111222'];
        $this->postJson('/api/v1/parties', $payload)->assertCreated();
        $this->postJson('/api/v1/parties', $payload)->assertStatus(422)->assertJsonValidationErrors('document_number');
    }

    public function test_party_search_by_name_or_document(): void
    {
        $user = $this->actingAsUser($this->makeUser('agent'));
        Party::factory()->create(['company_id' => $user->company_id, 'full_name' => 'Juana Ficticia', 'document_number' => '27123456']);
        Party::factory()->create(['company_id' => $user->company_id, 'full_name' => 'Pedro Inventado', 'document_number' => '30999888']);

        $this->getJson('/api/v1/parties?q=juana')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/parties?q=27.123.456')->assertJsonCount(1, 'data');
    }
}
