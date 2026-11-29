<?php

namespace Tests\Feature;

use App\Domains\Authentication\Models\RefreshToken;
use App\Domains\Authentication\Models\Role;
use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\RepositoryContract\AuthenticationRepository;
use App\Domains\Authentication\Services\TokenService;
use Database\Factories\UserFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

final class AuthenticationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_login_me_rotation_replay_and_logout_preserve_http_contract(): void
    {
        $user = $this->user();
        $apartment = $this->apartment($user, true);
        $login = $this->postJson('/auth/login', ['EMAIL' => $user->Email, 'PASSWORD' => 'TestPassword123!'])
            ->assertOk()->assertJsonPath('userId', $user->Id)->assertJsonPath('roles', ['Admin'])
            ->assertJsonPath('apartments.0.id', $apartment)->assertJsonStructure(['accessToken', 'accessTokenExpiresAt', 'refreshToken', 'refreshTokenExpiresAt']);
        $this->assertStringContainsString('|', $login->json('accessToken'));
        $this->assertSame(64, strlen($login->json('refreshToken')));
        $token = PersonalAccessToken::findToken($login->json('accessToken'));
        $this->assertSame(['roles:Admin'], $token->abilities);
        $this->assertSame($user->Id, $token->tokenable_id);
        $this->withToken($login->json('accessToken'))->getJson('/auth/me')->assertOk()->assertJsonPath('apartments.0.isActive', true);

        $rotated = $this->postJson('/auth/refresh-token', ['refreshToken' => $login->json('refreshToken')])->assertOk();
        $this->assertNotSame($login->json('refreshToken'), $rotated->json('refreshToken'));
        $other = $this->user();
        $otherTokens = app(TokenService::class)->generate($other, ['Admin']);
        $used = RefreshToken::where('TokenHash', TokenService::hash($login->json('refreshToken')))->firstOrFail();
        $this->assertNotNull($used->UsedAt);
        $this->assertNotNull($used->RevokedAt);
        $this->assertNotNull($used->ReplacedByTokenId);
        $this->postJson('/auth/refresh-token', ['refreshToken' => $login->json('refreshToken')])
            ->assertUnauthorized()->assertJsonPath('code', 'auth.invalid_refresh_token');
        $this->assertSame(0, RefreshToken::where('UserId', $user->Id)->whereNull('RevokedAt')->count());
        $this->assertDatabaseHas('RefreshTokens', [
            'TokenHash' => TokenService::hash($otherTokens['refreshToken']), 'RevokedAt' => null,
        ]);
        $this->postJson('/auth/refresh-token', ['refreshToken' => $rotated->json('refreshToken')])->assertUnauthorized();

        $new = app(TokenService::class)->generate($user, ['Admin']);
        $this->withToken($new['accessToken'])->postJson('/auth/logout', ['refreshToken' => 'unknown'])->assertOk()->assertJsonPath('revokedTokenCount', 0);
        $this->postJson('/auth/logout', ['refreshToken' => $new['refreshToken']])->assertOk()->assertJsonPath('revokedTokenCount', 1);
        $this->postJson('/auth/logout', [])->assertOk()->assertJsonPath('revokedTokenCount', 0);
        // Access tokens retain their original short lifetime after refresh revocation.
        $this->getJson('/auth/me')->assertOk();
    }

    public function test_lockout_commits_failures_and_inactive_account_errors_are_exact(): void
    {
        $user = $this->user();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/auth/login', ['email' => $user->Email, 'password' => 'incorrect'])
                ->assertUnauthorized()->assertJsonPath('detail', 'Incorrect email or password.');
        }
        $this->assertSame(0, $user->fresh()->AccessFailedCount);
        $this->assertTrue($user->fresh()->LockoutEnd->isFuture());
        $this->postJson('/auth/login', ['email' => $user->Email, 'password' => 'TestPassword123!'])
            ->assertForbidden()->assertJsonPath('code', 'auth.locked_account');
        $this->travel(11)->minutes();
        $this->postJson('/auth/login', ['email' => $user->Email, 'password' => 'TestPassword123!'])->assertOk();
        $this->travelBack();
        $user->update(['IsActive' => false]);
        $this->postJson('/auth/login', ['email' => $user->Email, 'password' => 'TestPassword123!'])
            ->assertForbidden()->assertJsonPath('detail', 'Your account is inactive. Contact an administrator.');
        $tokens = app(TokenService::class)->generate($user, ['Admin']);
        $this->postJson('/auth/refresh-token', ['refreshToken' => $tokens['refreshToken']])
            ->assertForbidden()->assertJsonPath('detail', 'Your account is inactive.');
    }

    public function test_single_inactive_apartment_is_granted_but_only_me_lists_it(): void
    {
        $user = $this->user();
        $apartment = $this->apartment($user, false);
        $login = $this->postJson('/auth/login', ['email' => $user->Email, 'password' => 'TestPassword123!'])
            ->assertOk()->assertJsonPath('apartments', []);
        $this->assertDatabaseHas('ApartmentUsers', ['UserId' => $user->Id, 'ApartmentId' => $apartment]);
        $this->withToken($login->json('accessToken'))->getJson('/auth/me')->assertOk()->assertJsonPath('apartments.0.isActive', false);
    }

    public function test_single_apartment_grant_requires_successful_admin_login_and_is_idempotent(): void
    {
        $user = $this->user();
        $apartment = $this->apartment($user, true);
        $credentials = ['email' => $user->Email, 'password' => 'TestPassword123!'];
        $this->postJson('/auth/login', array_replace($credentials, ['password' => 'incorrect']))->assertUnauthorized();
        $this->assertDatabaseMissing('ApartmentUsers', ['UserId' => $user->Id]);

        $user->roles()->detach();
        $this->postJson('/auth/login', $credentials)->assertOk()->assertJsonPath('roles', [])->assertJsonPath('apartments', []);
        $this->assertDatabaseMissing('ApartmentUsers', ['UserId' => $user->Id]);

        $user->roles()->attach(Role::where('Name', 'Admin')->value('Id'));
        $this->postJson('/auth/login', $credentials)->assertOk()->assertJsonPath('apartments.0.id', $apartment);
        $this->postJson('/auth/login', $credentials)->assertOk()->assertJsonPath('apartments.0.id', $apartment);
        $this->assertSame(1, DB::table('ApartmentUsers')->where('UserId', $user->Id)->count());
    }

    public function test_apartment_grant_failure_rolls_back_login_state_without_issuing_tokens(): void
    {
        $user = $this->user();
        $this->apartment($user, true);
        $user->update(['AccessFailedCount' => 3]);
        DB::statement('ALTER TABLE "ApartmentUsers" ADD CONSTRAINT auth_grant_failure CHECK ("UserId" <> \''.$user->Id.'\')');

        try {
            try {
                app(AuthenticationRepository::class)->login(['email' => $user->Email, 'password' => 'TestPassword123!']);
                $this->fail('A failed apartment grant must fail the login transaction.');
            } catch (QueryException $exception) {
                $this->assertSame('23514', $exception->errorInfo[0]);
            }

            $this->assertSame(3, $user->fresh()->AccessFailedCount);
            $this->assertDatabaseMissing('ApartmentUsers', ['UserId' => $user->Id]);
            $this->assertDatabaseMissing('RefreshTokens', ['UserId' => $user->Id]);
            $this->assertSame(0, $user->tokens()->count());
        } finally {
            DB::statement('ALTER TABLE "ApartmentUsers" DROP CONSTRAINT auth_grant_failure');
        }
    }

    public function test_multiple_apartments_do_not_auto_grant_and_token_roles_are_snapshots(): void
    {
        $user = $this->user();
        $this->apartment($user, true);
        $this->apartment($user, true);
        $login = $this->postJson('/auth/login', ['email' => $user->Email, 'password' => 'TestPassword123!'])
            ->assertOk()->assertJsonPath('apartments', []);
        $this->assertSame(0, DB::table('ApartmentUsers')->where('UserId', $user->Id)->count());
        $user->roles()->detach();
        $this->withToken($login->json('accessToken'))->getJson('/auth/me')->assertOk()->assertJsonPath('roles', ['Admin']);
        $this->getJson('/roles')->assertOk();
        $renewed = $this->postJson('/auth/refresh-token', ['refreshToken' => $login->json('refreshToken')])->assertOk();
        $this->withToken($renewed->json('accessToken'))->getJson('/roles')->assertForbidden();
        $this->travel(16)->minutes();
        $this->withToken($login->json('accessToken'))->getJson('/auth/me')->assertUnauthorized();
        $this->travelBack();
    }

    public function test_logout_is_owned_and_counts_even_expired_refresh_rows(): void
    {
        $actor = $this->user();
        $other = $this->user();
        $mine = app(TokenService::class)->generate($actor, ['Admin']);
        $theirs = app(TokenService::class)->generate($other, ['Admin']);
        RefreshToken::where('UserId', $actor->Id)->update(['ExpiresAt' => now()->subDay()]);
        $this->withToken($mine['accessToken'])->postJson('/auth/logout', ['refreshToken' => $theirs['refreshToken']])->assertOk()->assertJsonPath('revokedTokenCount', 0);
        $this->postJson('/auth/logout', ['refreshToken' => '   '])->assertOk()->assertJsonPath('revokedTokenCount', 1);
        $this->assertDatabaseHas('RefreshTokens', ['UserId' => $other->Id, 'RevokedAt' => null]);
    }

    public function test_validation_and_anonymous_protected_routes(): void
    {
        $this->postJson('/auth/login', [])->assertStatus(400)->assertJsonStructure(['errors' => ['Email', 'Password']]);
        $this->postJson('/auth/refresh-token', [])->assertStatus(400)->assertJsonStructure(['errors' => ['RefreshToken']]);
        $this->postJson('/auth/login', ['email' => 'missing@example.test', 'password' => 'anything'])->assertUnauthorized();
        $this->postJson('/auth/refresh-token', ['refreshToken' => 'missing'])->assertUnauthorized();
        $this->getJson('/auth/me')->assertUnauthorized();
        $this->postJson('/auth/logout', [])->assertUnauthorized();
        $this->withToken('legacy.jwt.token')->getJson('/auth/me')->assertUnauthorized();
    }

    private function user(): User
    {
        $role = Role::firstOrCreate(['Name' => 'Admin'], ['Id' => (string) Str::uuid(), 'NormalizedName' => 'ADMIN', 'Description' => 'Admin', 'ConcurrencyStamp' => (string) Str::uuid()]);
        $user = UserFactory::new()->create();
        $user->roles()->attach($role->Id);
        return $user;
    }

    private function apartment(User $creator, bool $active): string
    {
        $id = (string) Str::uuid();
        DB::table('Apartments')->insert(['Id' => $id, 'Name' => 'Fixture '.$id, 'HeatingType' => 'CentralHeating', 'PaymentDueDay' => 15, 'IsActive' => $active, 'CreatedAt' => now(), 'CreatedByUserId' => $creator->Id]);
        return $id;
    }
}
