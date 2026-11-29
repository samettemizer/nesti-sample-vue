<?php

namespace Tests\Feature;

use App\Domains\Authentication\Models\RefreshToken;
use App\Domains\Authentication\Models\Role;
use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\Services\IdentityPassword;
use App\Domains\Authentication\Services\TokenService;
use App\Domains\PanelUsers\RepositoryContract\PanelUsersRepository;
use Database\Factories\UserFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PanelUsersTest extends TestCase
{
    use DatabaseTransactions;

    private User $actor;
    private string $apartment;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (Role::NAMES as $name) {
            Role::firstOrCreate(['Name' => $name], ['Id' => (string) Str::uuid(), 'NormalizedName' => strtoupper($name), 'Description' => $name, 'ConcurrencyStamp' => (string) Str::uuid()]);
        }
        $this->actor = $this->user('Admin');
        $this->apartment = $this->apartment($this->actor);
        $this->grant($this->actor, $this->apartment);
        $this->withToken(app(TokenService::class)->generate($this->actor, ['Admin'])['accessToken']);
    }

    public function test_all_six_panel_routes_and_hidden_grant_preservation(): void
    {
        $created = $this->postJson('/panel-users', [
            'fullName' => ' New Person ', 'email' => ' new-'.Str::uuid().'@example.test ', 'password' => 'StrongPassword123',
            'roles' => [' Auditor ', 'Auditor'], 'apartmentIds' => [$this->apartment, $this->apartment],
        ])->assertCreated()->assertJsonPath('fullName', 'New Person')->assertJsonPath('roles', ['Auditor']);
        $id = $created->json('userId');
        $created->assertHeader('Location', '/panel-users/'.$id);
        $target = User::findOrFail($id);
        $this->assertSame(['Auditor'], $target->roles()->pluck('Name')->all());
        $this->assertSame([$this->apartment], DB::table('ApartmentUsers')->where('UserId', $id)->pluck('ApartmentId')->all());
        $hidden = $this->apartment($target);
        $this->grant($target, $hidden);
        $this->refresh($target);

        $this->getJson('/roles')->assertOk()->assertJsonCount(4)->assertJsonPath('0.name', 'Admin');
        $this->getJson('/panel-users?search=New%20Person&pageSize=0')->assertOk()
            ->assertJsonPath('pageSize', 25)->assertJsonPath('totalCount', 1)
            ->assertJsonCount(1, 'items.0.apartments')->assertJsonPath('items.0.apartments.0.apartmentId', $this->apartment);
        $updated = $this->putJson('/panel-users/'.$id, ['fullName' => 'Changed', 'isActive' => true, 'roles' => ['Treasurer'], 'apartmentIds' => [$this->apartment]])
            ->assertOk()->assertJsonPath('roles', ['Treasurer'])->assertJsonPath('revokedTokenCount', 0);
        $this->assertEqualsCanonicalizing([$this->apartment, $hidden], $updated->json('apartmentIds'));
        $this->assertDatabaseHas('RefreshTokens', ['UserId' => $id, 'RevokedAt' => null]);
        $this->postJson('/panel-users/'.$id.'/reset-password', ['newPassword' => 'ChangedPassword123'])
            ->assertOk()->assertJsonPath('revokedTokenCount', 1);
        $this->assertTrue(app(IdentityPassword::class)->verify('ChangedPassword123', $target->fresh()->PasswordHash));
        $this->refresh($target);
        $this->deleteJson('/panel-users/'.$id)->assertOk()->assertJsonPath('isActive', false)->assertJsonPath('revokedTokenCount', 1);
        $this->assertDatabaseHas('Users', ['Id' => $id, 'IsActive' => false]);
    }

    public function test_grant_updates_replace_only_actor_scope_and_preserve_existing_added_at(): void
    {
        $target = $this->user('Auditor');
        $retained = $this->apartment($this->actor);
        $added = $this->apartment($this->actor);
        $hidden = $this->apartment($target);
        $this->grant($this->actor, $retained);
        $this->grant($this->actor, $added);
        foreach ([$this->apartment, $retained, $hidden] as $apartment) {
            $this->grant($target, $apartment);
        }
        $addedAt = now()->subDay()->startOfSecond();
        DB::table('ApartmentUsers')->where('UserId', $target->Id)->update(['AddedAt' => $addedAt]);

        $updated = $this->putJson('/panel-users/'.$target->Id, [
            'fullName' => 'Scoped target', 'isActive' => true, 'roles' => ['Auditor'], 'apartmentIds' => [$retained, $added],
        ])->assertOk();

        $this->assertEqualsCanonicalizing([$retained, $added, $hidden], $updated->json('apartmentIds'));
        $this->assertDatabaseMissing('ApartmentUsers', ['UserId' => $target->Id, 'ApartmentId' => $this->apartment]);
        foreach ([$retained, $hidden] as $apartment) {
            $this->assertDatabaseHas('ApartmentUsers', ['UserId' => $target->Id, 'ApartmentId' => $apartment, 'AddedAt' => $addedAt]);
        }
        $this->assertDatabaseHas('ApartmentUsers', ['UserId' => $target->Id, 'ApartmentId' => $added]);
        $listed = $this->getJson('/panel-users?search=Scoped%20target&activeOnly=true')->assertOk()->assertJsonPath('totalCount', 1);
        $this->assertEqualsCanonicalizing([$retained, $added], array_column($listed->json('items.0.apartments'), 'apartmentId'));
    }

    public function test_creation_assignments_do_not_leak_or_reapply_on_later_saves(): void
    {
        $repository = app(PanelUsersRepository::class);
        $created = $repository->createUser($this->actor->Id, [
            'fullName' => 'Panel observer', 'email' => Str::uuid().'@example.test',
            'password' => 'StrongPassword123', 'roles' => ['Auditor'], 'apartmentIds' => [$this->apartment],
        ]);
        $user = User::findOrFail($created['userId']);
        $ordinary = UserFactory::new()->create();
        $this->assertSame([], $ordinary->roles()->pluck('Name')->all());
        $this->assertFalse(DB::table('ApartmentUsers')->where('UserId', $ordinary->Id)->exists());

        $user->roles()->sync([Role::where('Name', 'Treasurer')->value('Id')]);
        DB::table('ApartmentUsers')->where('UserId', $user->Id)->delete();
        $user->FullName = 'Updated without reassignment';
        $user->save();
        $this->assertSame(['Treasurer'], $user->fresh()->roles()->pluck('Name')->all());
        $this->assertFalse(DB::table('ApartmentUsers')->where('UserId', $user->Id)->exists());
    }

    public function test_failed_apartment_grant_rolls_back_user_roles_and_prior_grants(): void
    {
        $blockedApartment = $this->apartment($this->actor);
        $this->grant($this->actor, $blockedApartment);
        $actorId = $this->actor->Id;
        DB::statement('ALTER TABLE "ApartmentUsers" ADD CONSTRAINT "RejectObserverGrant" CHECK ("ApartmentId" <> \''.$blockedApartment.'\' OR "UserId" = \''.$actorId.'\')');
        $before = [
            DB::table('Users')->count(), DB::table('UserRoles')->count(), DB::table('ApartmentUsers')->count(),
        ];
        $email = Str::uuid().'@example.test';
        try {
            app(PanelUsersRepository::class)->createUser($actorId, [
                'fullName' => 'Rollback panel user', 'email' => $email, 'password' => 'StrongPassword123',
                'roles' => ['Auditor'], 'apartmentIds' => [$this->apartment, $blockedApartment],
            ]);
            $this->fail('The rejected second grant must abort creation.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', $exception->errorInfo[0]);
        }
        $this->assertDatabaseMissing('Users', ['Email' => $email]);
        $this->assertSame($before, [
            DB::table('Users')->count(), DB::table('UserRoles')->count(), DB::table('ApartmentUsers')->count(),
        ]);
    }

    public function test_disjoint_target_mutations_are_forbidden_and_leave_account_and_tokens_untouched(): void
    {
        $target = $this->user('Admin');
        $this->grant($target, $this->apartment($target));
        $token = $this->refresh($target);
        $before = $target->fresh()->getAttributes();
        $this->putJson('/panel-users/'.$target->Id, ['fullName' => 'Hacked', 'isActive' => false, 'roles' => ['Auditor'], 'apartmentIds' => [$this->apartment]])
            ->assertForbidden()->assertJsonPath('code', 'user.access_denied');
        $this->postJson('/panel-users/'.$target->Id.'/reset-password', ['newPassword' => 'ChangedPassword123'])
            ->assertForbidden()->assertJsonPath('detail', 'You do not have permission to manage this user.');
        $this->deleteJson('/panel-users/'.$target->Id)->assertForbidden()->assertJsonPath('code', 'user.access_denied');
        $this->assertSame($before, $target->fresh()->getAttributes());
        $this->assertNull($token->fresh()->RevokedAt);

        $this->grant($target, $this->apartment);
        $this->postJson('/panel-users/'.$target->Id.'/reset-password', ['newPassword' => 'ChangedPassword123'])->assertOk();
    }

    public function test_shared_grant_check_precedes_self_rule_and_last_admin_is_protected(): void
    {
        DB::table('ApartmentUsers')->where('UserId', $this->actor->Id)->delete();
        $this->deleteJson('/panel-users/'.$this->actor->Id)->assertForbidden()->assertJsonPath('code', 'user.access_denied');
        $this->grant($this->actor, $this->apartment);
        $this->deleteJson('/panel-users/'.$this->actor->Id)->assertStatus(422)->assertJsonPath('code', 'user.self_deactivation');
        $this->putJson('/panel-users/'.$this->actor->Id, ['fullName' => 'Still Active', 'isActive' => true, 'roles' => ['Auditor'], 'apartmentIds' => [$this->apartment]])
            ->assertStatus(422)->assertJsonPath('code', 'user.last_admin');
        $this->assertTrue($this->actor->fresh()->roles()->where('Name', 'Admin')->exists());
    }

    public function test_validation_missing_target_invalid_role_password_and_scope_errors(): void
    {
        $this->postJson('/panel-users', [])->assertStatus(400)->assertJsonStructure(['errors' => ['FullName', 'Email', 'Password', 'Roles', 'ApartmentIds']]);
        $missing = (string) Str::uuid();
        $this->deleteJson('/panel-users/'.$missing)->assertNotFound()->assertJsonPath('code', 'user.not_found');
        $this->postJson('/panel-users/'.$missing.'/reset-password', ['newPassword' => 'StrongPassword123'])->assertNotFound();
        $input = ['fullName' => 'New', 'email' => Str::uuid().'@example.test', 'password' => 'StrongPassword123', 'roles' => ['admin'], 'apartmentIds' => [$this->apartment]];
        $this->postJson('/panel-users', $input)->assertStatus(400)->assertJsonPath('code', 'user.invalid_role');
        $input['roles'] = ['Auditor'];
        $input['password'] = 'lowercaseonly';
        $this->postJson('/panel-users', $input)->assertStatus(400)->assertJsonPath('code', 'user.creation_failed');
        $input['password'] = 'StrongPassword123';
        $input['apartmentIds'] = [(string) Str::uuid()];
        $this->postJson('/panel-users', $input)->assertForbidden()->assertJsonPath('code', 'apartment.access_denied');
        $this->assertDatabaseMissing('Users', ['Email' => $input['email']]);
        $this->getJson('/panel-users?apartmentId='.$input['apartmentIds'][0])->assertForbidden();
        $input['email'] = $this->actor->Email;
        $this->postJson('/panel-users', $input)->assertConflict()->assertJsonPath('code', 'user.email_already_registered');
        $this->withToken(app(TokenService::class)->generate($this->actor, ['Auditor'])['accessToken']);
        $this->getJson('/roles')->assertForbidden();
    }

    private function user(string $role): User
    {
        $email = Str::uuid().'@example.test';
        $user = User::create([
            'Id' => (string) Str::uuid(), 'FullName' => 'Fixture '.$role, 'Email' => $email, 'NormalizedEmail' => strtoupper($email),
            'UserName' => $email, 'NormalizedUserName' => strtoupper($email), 'EmailConfirmed' => true,
            'PasswordHash' => app(IdentityPassword::class)->hash('StrongPassword123'), 'SecurityStamp' => (string) Str::uuid(),
            'ConcurrencyStamp' => (string) Str::uuid(), 'PhoneNumberConfirmed' => false, 'TwoFactorEnabled' => false,
            'LockoutEnabled' => true, 'AccessFailedCount' => 0, 'IsActive' => true, 'CreatedAt' => now(),
        ]);
        $user->roles()->attach(Role::where('Name', $role)->value('Id'));
        return $user;
    }

    private function apartment(User $creator): string
    {
        $id = (string) Str::uuid();
        DB::table('Apartments')->insert(['Id' => $id, 'Name' => 'Fixture '.$id, 'HeatingType' => 'CentralHeating', 'PaymentDueDay' => 15, 'IsActive' => true, 'CreatedAt' => now(), 'CreatedByUserId' => $creator->Id]);
        return $id;
    }

    private function grant(User $user, string $apartment): void
    {
        DB::table('ApartmentUsers')->insert(['UserId' => $user->Id, 'ApartmentId' => $apartment, 'AddedAt' => now()]);
    }

    private function refresh(User $user): RefreshToken
    {
        return RefreshToken::create(['Id' => (string) Str::uuid(), 'UserId' => $user->Id, 'TokenHash' => base64_encode(hash('sha256', random_bytes(48), true)), 'CreatedAt' => now(), 'ExpiresAt' => now()->addDay()]);
    }
}

