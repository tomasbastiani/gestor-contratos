<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_creates_company_and_owner(): void
    {
        $res = $this->postJson('/api/v1/auth/register', [
            'company_name' => 'Inmobiliaria Prueba',
            'name' => 'Ana Prueba',
            'email' => 'ana@prueba.test',
            'password' => 'secreto123',
            'password_confirmation' => 'secreto123',
        ]);

        $res->assertCreated()->assertJsonStructure(['token', 'user' => ['id', 'role', 'company' => ['id', 'name']]]);
        $this->assertSame('owner', $res->json('user.role'));
        $this->assertFalse($res->json('user.company.ai_enabled'));
    }

    public function test_login_and_me_and_logout(): void
    {
        $user = $this->makeUser('agent');

        $res = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $token = $res->json('token');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.email', $user->email);
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $user = $this->makeUser();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'mala'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = $this->makeUser();
        $user->update(['is_active' => false]);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(422);
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/v1/properties')->assertUnauthorized();
    }

    public function test_agent_cannot_manage_users_or_company(): void
    {
        $this->actingAsUser($this->makeUser('agent'));
        $this->getJson('/api/v1/users')->assertForbidden();
        $this->putJson('/api/v1/company', ['ai_enabled' => true])->assertForbidden();
    }

    public function test_owner_manages_users_of_own_company_only(): void
    {
        $owner = $this->actingAsUser($this->makeUser('owner'));
        $this->postJson('/api/v1/users', ['name' => 'Nuevo', 'email' => 'nuevo@x.test', 'password' => 'password1', 'role' => 'agent'])
            ->assertCreated();
        $this->assertSame($owner->company_id, User::where('email', 'nuevo@x.test')->first()->company_id);

        $other = $this->makeUser('agent');
        $this->getJson("/api/v1/users/{$other->id}")->assertForbidden();
        $this->getJson('/api/v1/users')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_owner_updates_company_settings(): void
    {
        $this->actingAsUser($this->makeUser('owner'));
        $this->putJson('/api/v1/company', [
            'ai_enabled' => true,
            'alert_settings' => ['end_of_contract' => [120, 30]],
            'critical_fields' => ['start_date', 'end_date'],
        ])->assertOk()
            ->assertJsonPath('data.ai_enabled', true)
            ->assertJsonPath('data.alert_settings.end_of_contract', [120, 30])
            ->assertJsonPath('data.critical_fields', ['start_date', 'end_date']);
    }
}
