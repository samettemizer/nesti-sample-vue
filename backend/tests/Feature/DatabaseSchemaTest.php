<?php

namespace Tests\Feature;

use App\Domains\Authentication\Services\IdentityPassword;
use Database\Factories\MemberFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    use DatabaseTransactions;

    private const DOMAIN_TABLES = [
        'Announcements', 'ApartmentExpenseSettings', 'ApartmentUsers', 'Apartments', 'MemberBalanceItems',
        'MemberBalances', 'Members', 'RefreshTokens', 'RoleClaims', 'Roles', 'Transactions', 'UserClaims',
        'UserLogins', 'UserRoles', 'UserTokens', 'Users',
    ];

    public function test_create_migrations_refuse_existing_domain_tables(): void
    {
        foreach (glob(database_path('migrations/2026_10_09_*_create_*_table.php')) as $file) {
            $migration = require $file;
            try {
                DB::transaction(fn () => $migration->up());
                $this->fail(basename($file).' accepted an existing domain table.');
            } catch (QueryException $exception) {
                $this->assertSame('42P07', $exception->errorInfo[0]);
            }
        }
    }

    public function test_factories_use_identity_hashes_and_pascal_case_columns(): void
    {
        $user = UserFactory::new()->create();
        $this->assertTrue(app(IdentityPassword::class)->verify('TestPassword123!', $user->PasswordHash));
        $this->assertSame(mb_strtoupper($user->Email), $user->NormalizedEmail);
        $this->assertTrue($user->IsActive);
    }

    public function test_sanctum_tokens_reference_uuid_users(): void
    {
        $user = UserFactory::new()->create();
        $token = $user->createToken('schema-test', ['roles:Admin'], now()->addMinutes(15));
        $this->assertSame($user->Id, $token->accessToken->tokenable_id);
        $this->assertSame(['roles:Admin'], $token->accessToken->abilities);
        $this->assertNotNull($token->accessToken->expires_at);
    }

    public function test_composite_balance_key_and_cascade_are_preserved(): void
    {
        $member = MemberFactory::new()->create();
        DB::table('MemberBalanceItems')->insert([
            'MemberId' => $member->Id, 'ApartmentId' => $member->ApartmentId, 'ExpenseType' => 'Dues',
            'AccrualTotal' => '1.005', 'PaymentTotal' => '0', 'Balance' => '1.005', 'UpdatedAt' => now(),
        ]);
        $this->assertSame('1.01', DB::table('MemberBalanceItems')->where('MemberId', $member->Id)->value('Balance'));
        $member->delete();
        $this->assertFalse(DB::table('MemberBalanceItems')->where('MemberId', $member->Id)->exists());
    }

    public function test_partial_unique_index_blocks_duplicate_accrual_but_allows_payments(): void
    {
        $member = MemberFactory::new()->create();
        $movement = [
            'ApartmentId' => $member->ApartmentId, 'MemberId' => $member->Id,
            'ExpenseType' => 'Dues', 'Direction' => 'Accrual', 'Amount' => '1000.00',
            'PeriodYear' => 2026, 'PeriodMonth' => 10, 'DueDate' => null, 'Description' => null,
            'TransactionDate' => '2026-10-01', 'RecordedAt' => now(), 'CreatedByUserId' => null,
        ];
        DB::table('Transactions')->insert(['Id' => (string) Str::uuid()] + $movement);
        try {
            DB::transaction(fn () => DB::table('Transactions')->insert(['Id' => (string) Str::uuid()] + $movement));
            $this->fail('Duplicate accrual was accepted.');
        } catch (QueryException $exception) {
            $this->assertSame('23505', $exception->errorInfo[0]);
        }
        $movement['Direction'] = 'Payment';
        foreach (range(1, 2) as $unused) {
            DB::table('Transactions')->insert(['Id' => (string) Str::uuid()] + $movement);
        }
        $this->assertSame(3, DB::table('Transactions')->where('MemberId', $member->Id)->count());
    }

    public function test_fresh_migrations_and_full_rollback_preserve_unrelated_tables(): void
    {
        $this->useIsolatedSchema();
        DB::statement('CREATE TABLE "UnrelatedData" ("Value" text NOT NULL)');
        DB::table('UnrelatedData')->insert(['Value' => 'Preserve me']);
        $migrator = app('migrator');
        $migrator->getRepository()->createRepository();
        $paths = [database_path('migrations')];

        foreach (range(1, 2) as $unused) {
            $migrator->run($paths);
            $this->assertEqualsCanonicalizing(
                [...self::DOMAIN_TABLES, 'UnrelatedData', 'migrations', 'personal_access_tokens'],
                array_keys($this->tableRows()),
            );
            $migrator->rollback($paths);

            $this->assertSame(['UnrelatedData', 'migrations'], array_keys($this->tableRows()));
            $this->assertSame('Preserve me', DB::table('UnrelatedData')->value('Value'));
            $this->assertSame(0, DB::table('migrations')->count());
        }
    }

    public function test_create_migrations_roll_back_populated_tables(): void
    {
        $this->useIsolatedSchema();
        $files = glob(database_path('migrations/2026_10_09_*_create_*_table.php'));
        foreach ($files as $file) {
            (require $file)->up();
        }
        $this->assertEqualsCanonicalizing(self::DOMAIN_TABLES, array_keys($this->tableRows()));

        // An unspecified PostgreSQL timestamp precision must retain microseconds.
        DB::table('Apartments')->insert([
            'Id' => (string) Str::uuid(), 'Name' => 'Precision test', 'HeatingType' => 'CentralHeating',
            'PaymentDueDay' => 1, 'IsActive' => true, 'CreatedByUserId' => (string) Str::uuid(),
            'CreatedAt' => '2026-10-09 12:34:56.123456+00',
        ]);
        $this->assertSame('123456', DB::selectOne('SELECT to_char("CreatedAt", \'US\') AS value FROM "Apartments"')->value);
        $roleId = (string) Str::uuid();
        DB::table('Roles')->insert(['Id' => $roleId, 'Description' => 'Identity test']);
        DB::table('RoleClaims')->insert(['Id' => 100, 'RoleId' => $roleId]);
        $this->assertSame(1, DB::table('RoleClaims')->insertGetId(['RoleId' => $roleId], 'Id'));

        foreach (array_reverse($files) as $file) {
            (require $file)->down();
        }
        $this->assertSame([], $this->tableRows());
    }

    private function useIsolatedSchema(): void
    {
        $schema = 'migration_test_'.getmypid();
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        DB::statement('SET LOCAL search_path TO "'.$schema.'"');
    }

    /**
     * @return array<string, list<string>>
     */
    private function tableRows(): array
    {
        $rows = [];
        foreach (DB::select('SELECT tablename FROM pg_tables WHERE schemaname = current_schema() ORDER BY tablename') as $table) {
            $name = str_replace('"', '""', $table->tablename);
            $rows[$table->tablename] = array_column(DB::select('SELECT to_jsonb(record)::text AS data FROM "'.$name.'" record ORDER BY data'), 'data');
        }

        return $rows;
    }
}
