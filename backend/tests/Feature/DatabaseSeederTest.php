<?php

namespace Tests\Feature;

use App\Domains\Apartments\Models\Apartment;
use App\Domains\Authentication\Models\User;
use App\Domains\Transactions\Services\BalanceService;
use Database\Factories\MemberFactory;
use Database\Factories\UserFactory;
use Database\Seeders\ApartmentsSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MemberBalancesSeeder;
use Database\Seeders\MembersSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use DatabaseTransactions;

    private array $previousEnvironment = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['SEED_ADMIN_EMAIL' => 'seeder-test@example.test', 'SEED_ADMIN_PASSWORD' => 'SeederPassword123!', 'SEED_ADMIN_FULL_NAME' => 'Seed Admin'] as $key => $value) {
            $this->previousEnvironment[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null];
            $_ENV[$key] = $_SERVER[$key] = $value;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->previousEnvironment as $key => [$environment, $server]) {
            if ($environment === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $environment;
            }
            if ($server === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $server;
            }
        }
        parent::tearDown();
    }

    public function test_seeded_admin_can_access_the_apartment_and_balances_match_the_ledger(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->postJson('/auth/login', ['email' => env('SEED_ADMIN_EMAIL'), 'password' => env('SEED_ADMIN_PASSWORD')])
            ->assertOk()->assertJsonPath('roles', ['Admin']);
        $this->assertEqualsCanonicalizing([ApartmentsSeeder::ID, ApartmentsSeeder::ID2], array_column($response->json('apartments'), 'id'));
        foreach (['600.00', '-200.00'] as $index => $balance) {
            $totals = [
                'MemberId' => MembersSeeder::IDS[$index], 'ApartmentId' => ApartmentsSeeder::ID,
                'AccrualTotal' => '1000.00', 'PaymentTotal' => $index === 0 ? '400.00' : '1200.00', 'Balance' => $balance,
            ];
            $this->assertDatabaseHas('MemberBalances', $totals + ['EarliestDueDate' => $index === 0 ? '2026-10-15' : null]);
            $this->assertDatabaseHas('MemberBalanceItems', $totals + ['ExpenseType' => 'Dues']);
            $this->assertSame(2, DB::table('Transactions')->where('MemberId', MembersSeeder::IDS[$index])->count());
        }
    }

    public function test_reseeding_resets_users_tokens_and_domain_data_but_preserves_migrations(): void
    {
        $this->seed(DatabaseSeeder::class);
        $unrelated = MemberFactory::new()->create();
        $admin = User::where('NormalizedEmail', 'SEEDER-TEST@EXAMPLE.TEST')->firstOrFail();
        $admin->createToken('old-session');
        DB::table('RefreshTokens')->insert([
            'Id' => (string) Str::uuid(), 'UserId' => $admin->Id, 'TokenHash' => hash('sha256', 'old-refresh'),
            'CreatedAt' => now(), 'ExpiresAt' => now()->addDay(),
        ]);
        DB::table('UserClaims')->insert(['UserId' => $admin->Id, 'ClaimType' => 'old', 'ClaimValue' => 'claim']);
        Apartment::findOrFail(ApartmentsSeeder::ID)->update(['Name' => 'Changed apartment']);
        DB::table('Transactions')->insert([
            'Id' => (string) Str::uuid(), 'ApartmentId' => ApartmentsSeeder::ID, 'MemberId' => MembersSeeder::IDS[0],
            'ExpenseType' => 'Dues', 'Direction' => 'Payment', 'Amount' => '100.00', 'TransactionDate' => '2026-10-06', 'RecordedAt' => now(),
        ]);
        $migrations = DB::table('migrations')->orderBy('id')->get()->all();

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseMissing('Users', ['Id' => $admin->Id]);
        $this->assertDatabaseMissing('Members', ['Id' => $unrelated->Id]);
        $this->assertSame(1, DB::table('Users')->count());
        $this->assertSame(4, DB::table('Roles')->count());
        $this->assertDatabaseMissing('Apartments', ['Id' => $unrelated->ApartmentId]);
        $this->assertSame(2, DB::table('Members')->count());
        $this->assertSame(4, DB::table('Transactions')->count());
        $this->assertDatabaseHas('Apartments', ['Id' => ApartmentsSeeder::ID, 'Name' => 'Sample Apartments']);
        $this->assertDatabaseHas('MemberBalances', ['MemberId' => MembersSeeder::IDS[0], 'Balance' => '600.00']);
        foreach (['personal_access_tokens', 'RefreshTokens', 'UserClaims'] as $table) {
            $this->assertSame(0, DB::table($table)->count());
        }
        $this->assertEquals($migrations, DB::table('migrations')->orderBy('id')->get()->all());
    }

    public function test_individual_balance_seed_preserves_ledger_and_unrelated_data(): void
    {
        $this->seed(DatabaseSeeder::class);
        $unrelated = MemberFactory::new()->create();
        DB::table('MemberBalances')->where('MemberId', $unrelated->Id)->update(['Balance' => '123.45']);
        DB::table('Transactions')->insert([
            'Id' => (string) Str::uuid(), 'ApartmentId' => ApartmentsSeeder::ID, 'MemberId' => MembersSeeder::IDS[0],
            'ExpenseType' => 'Dues', 'Direction' => 'Payment', 'Amount' => '100.00', 'TransactionDate' => '2026-10-06', 'RecordedAt' => now(),
        ]);
        DB::table('MemberBalanceItems')->whereIn('MemberId', MembersSeeder::IDS)->delete();
        DB::table('MemberBalances')->whereIn('MemberId', MembersSeeder::IDS)->delete();

        $this->seed(MemberBalancesSeeder::class);

        $this->assertSame(5, DB::table('Transactions')->where('ApartmentId', ApartmentsSeeder::ID)->count());
        $this->assertDatabaseHas('MemberBalances', ['MemberId' => MembersSeeder::IDS[0], 'Balance' => '500.00']);
        $this->assertDatabaseHas('MemberBalanceItems', ['MemberId' => MembersSeeder::IDS[0], 'ExpenseType' => 'Dues', 'Balance' => '500.00']);
        $this->assertDatabaseHas('MemberBalances', ['MemberId' => $unrelated->Id, 'Balance' => '123.45']);
    }

    public function test_invalid_admin_password_preserves_existing_data(): void
    {
        $user = UserFactory::new()->create();
        $member = MemberFactory::new()->create();
        $roles = DB::table('Roles')->count();
        $_ENV['SEED_ADMIN_PASSWORD'] = $_SERVER['SEED_ADMIN_PASSWORD'] = 'weak';
        try {
            $this->seed(DatabaseSeeder::class);
            $this->fail('Invalid administrator credentials must be rejected.');
        } catch (RuntimeException) {
        }
        $this->assertSame($roles, DB::table('Roles')->count());
        $this->assertDatabaseHas('Users', ['Id' => $user->Id, 'PasswordHash' => $user->PasswordHash]);
        $this->assertDatabaseHas('Members', ['Id' => $member->Id]);
        $this->assertDatabaseMissing('Users', ['NormalizedEmail' => 'SEEDER-TEST@EXAMPLE.TEST']);
        $this->assertDatabaseMissing('Apartments', ['Id' => ApartmentsSeeder::ID]);
    }

    public function test_balance_failure_rolls_back_truncate_and_restores_existing_data(): void
    {
        $user = UserFactory::new()->create();
        $member = MemberFactory::new()->create();
        $token = $user->createToken('existing-session')->accessToken;
        $this->app->instance(BalanceService::class, new class extends BalanceService
        {
            public function recalculate(string $memberId, string $apartmentId): string
            {
                parent::recalculate($memberId, $apartmentId);
                throw new RuntimeException('Balance calculation failed.');
            }
        });
        try {
            $this->seed(DatabaseSeeder::class);
            $this->fail('A failed balance calculation must abort the entire seed.');
        } catch (RuntimeException) {
        }
        $this->assertDatabaseHas('Users', ['Id' => $user->Id, 'PasswordHash' => $user->PasswordHash]);
        $this->assertDatabaseHas('Members', ['Id' => $member->Id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->id, 'token' => $token->token]);
        $this->assertDatabaseMissing('Users', ['NormalizedEmail' => 'SEEDER-TEST@EXAMPLE.TEST']);
        foreach (['Apartments' => 'Id', 'ApartmentUsers' => 'ApartmentId', 'Members' => 'ApartmentId', 'Transactions' => 'ApartmentId', 'MemberBalances' => 'ApartmentId', 'MemberBalanceItems' => 'ApartmentId'] as $table => $column) {
            $this->assertDatabaseMissing($table, [$column => ApartmentsSeeder::ID]);
        }
    }
}
