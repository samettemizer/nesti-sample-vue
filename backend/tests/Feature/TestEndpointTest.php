<?php

namespace Tests\Feature;

use App\Domains\Authentication\Services\TokenService;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class TestEndpointTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_receives_exact_success_response(): void
    {
        $user = UserFactory::new()->create(['IsActive' => true]);
        $token = $this->app->make(TokenService::class)->generate($user, ['Admin'])['accessToken'];

        $this->withToken($token)->getJson('/test')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['success' => true])
            ->assertContent('{"success":true}');
    }

    public function test_non_admin_roles_and_users_without_roles_are_forbidden(): void
    {
        $user = UserFactory::new()->create(['IsActive' => true]);
        $tokens = $this->app->make(TokenService::class);

        foreach ([['AssistantAdmin'], ['Auditor'], ['Treasurer'], []] as $roles) {
            $token = $tokens->generate($user, $roles)['accessToken'];

            $this->withToken($token)->getJson('/test')->assertForbidden();
        }
    }

    public function test_missing_bearer_token_is_unauthorized(): void
    {
        $this->getJson('/test')->assertUnauthorized();
    }

    public function test_invalid_bearer_token_is_unauthorized(): void
    {
        $this->withToken('invalid-token')->getJson('/test')->assertUnauthorized();
    }
}
