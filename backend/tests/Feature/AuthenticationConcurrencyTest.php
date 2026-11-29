<?php

namespace Tests\Feature;

use App\Domains\Authentication\Models\RefreshToken;
use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\RepositoryContract\AuthenticationRepository;
use App\Domains\Authentication\Services\TokenService;
use Database\Factories\UserFactory;
use Illuminate\Http\Exceptions\HttpResponseException;
use Tests\Support\RunsConcurrentPostgres;
use Tests\TestCase;

final class AuthenticationConcurrencyTest extends TestCase
{
    use RunsConcurrentPostgres;

    public function test_concurrent_refresh_is_single_use_and_replay_revokes_the_rotated_token(): void
    {
        // Fixtures are committed so both independent PostgreSQL workers can see them.
        $user = UserFactory::new()->create();
        try {
            $initial = app(TokenService::class)->generate($user, ['Admin']);
            $consume = static function () use ($initial): array {
                try {
                    return ['status' => 200, 'body' => app(AuthenticationRepository::class)->refreshToken(['refreshToken' => $initial['refreshToken']])];
                } catch (HttpResponseException $exception) {
                    return ['status' => $exception->getResponse()->getStatusCode(), 'body' => json_decode($exception->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)];
                }
            };
            $results = $this->runConcurrentPostgres([$consume, $consume], static function () use ($user): void {
                User::whereKey($user->Id)->lockForUpdate()->firstOrFail();
            });

            $this->assertEqualsCanonicalizing([200, 401], array_column($results, 'status'));
            $success = collect($results)->firstWhere('status', 200)['body'];
            $failure = collect($results)->firstWhere('status', 401)['body'];
            $this->assertSame('auth.invalid_refresh_token', $failure['code']);
            $this->assertNotSame($initial['refreshToken'], $success['refreshToken']);

            $original = RefreshToken::where('TokenHash', TokenService::hash($initial['refreshToken']))->firstOrFail();
            $rotated = RefreshToken::where('TokenHash', TokenService::hash($success['refreshToken']))->firstOrFail();
            $this->assertNotNull($original->UsedAt);
            $this->assertNotNull($original->RevokedAt);
            $this->assertSame($rotated->Id, $original->ReplacedByTokenId);
            $this->assertNotNull($rotated->RevokedAt);
            $this->assertSame(2, RefreshToken::where('UserId', $user->Id)->count());
            $this->assertSame(0, RefreshToken::where('UserId', $user->Id)->whereNull('RevokedAt')->count());
            $this->postJson('/auth/refresh-token', ['refreshToken' => $success['refreshToken']])
                ->assertUnauthorized()->assertJsonPath('code', 'auth.invalid_refresh_token');
        } finally {
            $user->tokens()->delete();
            RefreshToken::where('UserId', $user->Id)->delete();
            $user->delete();
        }
    }
}
