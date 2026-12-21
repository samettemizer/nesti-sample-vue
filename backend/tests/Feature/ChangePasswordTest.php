<?php

namespace Tests\Feature;

use App\Domains\Authentication\Models\Role;
use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\Services\IdentityPassword;
use App\Domains\Authentication\Services\TokenService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class ChangePasswordTest extends TestCase
{
    use DatabaseTransactions;

    private const OLD = 'OldPassword123';
    private const NEW = 'NewPassword456';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (Role::NAMES as $name) {
            Role::firstOrCreate(['Name' => $name], ['Id' => (string) Str::uuid(), 'NormalizedName' => strtoupper($name), 'Description' => $name, 'ConcurrencyStamp' => (string) Str::uuid()]);
        }
    }

    public function test_valid_request_changes_password(): void
    {
        $user = $this->signedIn('Admin');

        $this->postJson('/auth/change-password', ['currentPassword' => self::OLD, 'newPassword' => self::NEW])
            ->assertOk()
            ->assertJsonPath('userId', $user->Id);

        $hash = $user->fresh()->PasswordHash;
        $this->assertTrue(app(IdentityPassword::class)->verify(self::NEW, $hash));
        $this->assertFalse(app(IdentityPassword::class)->verify(self::OLD, $hash));
    }

    public function test_auditor_can_change_own_password(): void
    {
        $user = $this->signedIn('Auditor');

        $this->postJson('/auth/change-password', ['currentPassword' => self::OLD, 'newPassword' => self::NEW])
            ->assertOk()
            ->assertJsonPath('userId', $user->Id);

        $this->assertTrue(app(IdentityPassword::class)->verify(self::NEW, $user->fresh()->PasswordHash));
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = $this->signedIn('Admin');
        $before = $user->fresh()->PasswordHash;

        $response = $this->postJson('/auth/change-password', ['currentPassword' => 'WrongPassword999', 'newPassword' => self::NEW]);

        $this->assertFieldError($response, 'currentPassword');
        $this->assertSame($before, $user->fresh()->PasswordHash);
    }

    public function test_weak_or_unchanged_new_password_is_rejected(): void
    {
        $user = $this->signedIn('Admin');
        $before = $user->fresh()->PasswordHash;

        $this->assertFieldError(
            $this->postJson('/auth/change-password', ['currentPassword' => self::OLD, 'newPassword' => 'short']),
            'newPassword',
        );
        $this->assertFieldError(
            $this->postJson('/auth/change-password', ['currentPassword' => self::OLD, 'newPassword' => self::OLD]),
            'newPassword',
        );
        $this->assertSame($before, $user->fresh()->PasswordHash);
    }

    public function test_requires_bearer_token(): void
    {
        $this->postJson('/auth/change-password', ['currentPassword' => self::OLD, 'newPassword' => self::NEW])
            ->assertUnauthorized();
    }

    private function signedIn(string $role): User
    {
        $email = 'change-'.Str::uuid().'@example.test';
        $user = User::create([
            'Id' => (string) Str::uuid(), 'FullName' => 'Password Changer', 'IsActive' => true,
            'CreatedAt' => now(), 'CreatedByUserId' => null,
            'UserName' => $email, 'NormalizedUserName' => mb_strtoupper($email),
            'Email' => $email, 'NormalizedEmail' => mb_strtoupper($email), 'EmailConfirmed' => true,
            'PasswordHash' => app(IdentityPassword::class)->hash(self::OLD),
            'SecurityStamp' => (string) Str::uuid(), 'ConcurrencyStamp' => (string) Str::uuid(),
            'PhoneNumber' => null, 'PhoneNumberConfirmed' => false, 'TwoFactorEnabled' => false,
            'LockoutEnd' => null, 'LockoutEnabled' => true, 'AccessFailedCount' => 0,
        ]);
        $user->roles()->attach(Role::where('Name', $role)->value('Id'));
        $this->withToken(app(TokenService::class)->generate($user, [$role])['accessToken']);

        return $user;
    }

    private function assertFieldError(TestResponse $response, string $field): void
    {
        $this->assertContains($response->status(), [400, 422]);
        $keys = array_map('strtolower', array_keys((array) $response->json('errors')));
        $this->assertContains(strtolower($field), $keys);
    }
}
