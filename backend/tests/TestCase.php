<?php

namespace Tests;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        // Los tests nunca acceden a internet.
        Http::preventStrayRequests();
    }

    protected function makeUser(string $role = 'owner', ?Company $company = null): User
    {
        $company ??= Company::factory()->create();

        return User::factory()->create(['company_id' => $company->id, 'role' => $role]);
    }

    protected function actingAsUser(User $user): User
    {
        Sanctum::actingAs($user);
        // Sanctum::actingAs no limpia el guard entre requests de un mismo test.
        app('auth')->forgetGuards();
        Sanctum::actingAs($user);

        return $user;
    }
}
