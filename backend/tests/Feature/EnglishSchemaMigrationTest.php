<?php

namespace Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EnglishSchemaMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private string $schema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->schema = 'english_migration_'.getmypid();
        DB::statement('CREATE SCHEMA "'.$this->schema.'"');
        DB::statement('SET LOCAL search_path TO "'.$this->schema.'"');
    }

    public function test_populated_upgrade_and_downgrade_preserve_data_keys_indexes_and_history(): void
    {
        $this->loadLegacyFixture();
        $before = $this->snapshot();
        $migration = $this->translation();

        $migration->up();

        $this->assertSame('3600.02', DB::table('MemberBalances')->value('Balance'));
        $this->assertSame('4000.04', DB::table('MemberBalances')->value('AccrualTotal'));
        $this->assertSame('400.02', DB::table('MemberBalances')->value('PaymentTotal'));
        $this->assertSame('599.99', DB::table('MemberBalanceItems')->where('ExpenseType', 'Dues')->value('Balance'));
        $this->assertSame('9999999999999999.99', DB::table('Transactions')->where('Id', $this->id(45))->value('Amount'));
        $this->assertSame(['CentralHeating', 'IndividualBoiler'], DB::table('Apartments')->orderBy('Id')->pluck('HeatingType')->all());
        $this->assertSame(['Owner', 'Tenant'], DB::table('Members')->orderBy('Id')->pluck('ResidentType')->all());
        foreach (['ApartmentExpenseSettings', 'MemberBalanceItems', 'Transactions'] as $table) {
            $this->assertSame(['BuildingRepairs', 'Dues', 'Fuel', 'OtherExpenses'], DB::table($table)->distinct()->orderBy('ExpenseType')->pluck('ExpenseType')->all());
        }
        $this->assertSame(['Accrual', 'Payment'], DB::table('Transactions')->distinct()->orderBy('Direction')->pluck('Direction')->all());
        $this->assertSame($this->id(10), DB::table('Members')->where('Id', $this->id(20))->value('ApartmentId'));
        $this->assertSame($this->id(1), DB::table('ApartmentUsers')->value('UserId'));
        $this->assertSame('opaque-password-hash', DB::table('Users')->value('PasswordHash'));
        $this->assertSame('01234567890123456789', DB::table('Users')->value('secondary_phone'));
        $this->assertSame('unchanged-token-hash', DB::table('personal_access_tokens')->value('token'));
        $this->assertSame(3, DB::table('migrations')->count());
        $this->assertSame($before['rows']['Users'], $this->snapshot()['rows']['Users']);
        $this->assertSame($before['rows']['__FuatAmcaMigrations'], $this->snapshot()['rows']['__FuatAmcaMigrations']);
        $this->assertEnglishSchemaContract();
        $this->assertEnglishUniquenessAndCascade();

        $english = $this->snapshot();
        $migration->up();
        $this->assertSame($english, $this->snapshot());

        $migration->down();
        $this->assertSame($before, $this->snapshot());
        $migration->down();
        $this->assertSame($before, $this->snapshot());
        $this->assertLegacyUniqueness();

        $migration->up();
        $this->assertSame($english, $this->snapshot());
    }

    public function test_fresh_english_installation_and_full_rollback_preserve_unrelated_tables(): void
    {
        DB::statement('CREATE TABLE "UnrelatedData" ("Value" text NOT NULL)');
        DB::table('UnrelatedData')->insert(['Value' => 'Preserve me']);
        $migrator = app('migrator');
        $migrator->getRepository()->createRepository();
        $paths = [database_path('migrations')];
        $migrator->run($paths);
        $before = $this->snapshot();

        $this->translation()->up();
        $this->assertSame($before, $this->snapshot());
        $this->assertEnglishSchemaContract();
        $migrator->rollback($paths);

        $this->assertSame(['UnrelatedData', 'migrations'], array_keys($this->snapshot()['rows']));
        $this->assertSame('Preserve me', DB::table('UnrelatedData')->value('Value'));
        $this->assertSame(0, DB::table('migrations')->count());
        $migrator->run($paths);
        $this->assertEnglishSchemaContract();
        $migrator->rollback($paths);
        $this->assertSame(['UnrelatedData', 'migrations'], array_keys($this->snapshot()['rows']));
        $this->assertSame(0, DB::table('migrations')->count());
    }

    public function test_initial_tables_roll_back_without_the_translation_migration(): void
    {
        $files = glob(database_path('migrations/2026_10_09_*_create_*_table.php'));
        foreach ($files as $file) {
            (require $file)->up();
        }
        $this->assertEnglishSchemaContract();

        // An unspecified PostgreSQL timestamp precision must retain microseconds.
        DB::table('Apartments')->insert([
            'Id' => $this->id(10), 'Name' => 'Precision test', 'HeatingType' => 'CentralHeating',
            'PaymentDueDay' => 1, 'IsActive' => true, 'CreatedByUserId' => $this->id(1),
            'CreatedAt' => '2026-10-09 12:34:56.123456+00',
        ]);
        $this->assertSame('123456', DB::selectOne('SELECT to_char("CreatedAt", \'US\') AS value FROM "Apartments"')->value);
        DB::table('Roles')->insert(['Id' => $this->id(2), 'Description' => 'Identity test']);
        DB::table('RoleClaims')->insert(['Id' => 100, 'RoleId' => $this->id(2)]);
        $this->assertSame(1, DB::table('RoleClaims')->insertGetId(['RoleId' => $this->id(2)], 'Id'));

        foreach (array_reverse($files) as $file) {
            (require $file)->down();
        }
        $this->assertSame([], $this->snapshot()['rows']);
    }

    public function test_name_collision_rolls_back_the_entire_upgrade_without_losing_uniqueness(): void
    {
        $this->loadLegacyFixture();
        DB::statement('CREATE TABLE "Apartments" ("UnrelatedValue" text)');
        DB::table('Apartments')->insert(['UnrelatedValue' => 'Do not overwrite']);
        $before = $this->snapshot();

        try {
            $this->translation()->up();
            $this->fail('An existing destination table must abort the upgrade.');
        } catch (QueryException $exception) {
            $this->assertSame('42P07', $exception->errorInfo[0]);
        }

        $this->assertSame($before, $this->snapshot());
        $this->assertLegacyUniqueness();
    }

    private function loadLegacyFixture(): void
    {
        // The legacy dumps hold private data and are git-ignored (*.sql), so a clean clone has none of them.
        foreach (['legacy-schema.sql', 'legacy-data.sql', 'legacy-uniqueness.sql'] as $fixture) {
            if (! is_file(base_path('tests/Fixtures/'.$fixture))) {
                $this->markTestSkipped('Legacy schema fixtures are not available');
            }
        }

        DB::unprepared(file_get_contents(base_path('tests/Fixtures/legacy-schema.sql')));
        DB::unprepared(file_get_contents(base_path('tests/Fixtures/legacy-data.sql')));
        DB::table('Users')->update(['secondary_phone' => '01234567890123456789']);
        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => \App\Domains\Authentication\Models\User::class,
            'tokenable_id' => $this->id(1), 'name' => 'Existing session', 'token' => 'unchanged-token-hash',
        ]);
        DB::statement('CREATE INDEX "CustomMemberNotes" ON "Members" ("Notes")');
    }

    private function assertEnglishSchemaContract(): void
    {
        $contract = file_get_contents(base_path('scripts/schema-contract.sql'));
        DB::unprepared(str_replace('public', $this->schema, $contract));
    }

    private function assertEnglishUniquenessAndCascade(): void
    {
        DB::beginTransaction();
        try {
            $transaction = (array) DB::table('Transactions')->where('Id', $this->id(40))->first();
            $transaction['Id'] = $this->id(90);
            try {
                DB::transaction(fn () => DB::table('Transactions')->insert($transaction));
                $this->fail('Duplicate English accrual was accepted.');
            } catch (QueryException $exception) {
                $this->assertSame('23505', $exception->errorInfo[0]);
            }
            $transaction['Direction'] = 'Payment';
            DB::table('Transactions')->insert($transaction);
            $transaction['Id'] = $this->id(91);
            DB::table('Transactions')->insert($transaction);
            $this->assertSame(8, DB::table('Transactions')->count());

            DB::table('Apartments')->where('Id', $this->id(10))->delete();
            foreach (['Members', 'MemberBalances', 'MemberBalanceItems', 'Transactions', 'ApartmentExpenseSettings', 'ApartmentUsers', 'Announcements'] as $table) {
                $this->assertSame(0, DB::table($table)->count(), $table.' must retain its cascading relationships.');
            }
            $this->assertSame(1, DB::table('Users')->count());
            $this->assertSame(1, DB::table('Apartments')->count());
        } finally {
            DB::rollBack();
        }
    }

    private function assertLegacyUniqueness(): void
    {
        DB::beginTransaction();
        try {
            DB::unprepared(file_get_contents(base_path('tests/Fixtures/legacy-uniqueness.sql')));
        } finally {
            DB::rollBack();
        }
    }

    private function translation(): Migration
    {
        return require database_path('migrations/2026_11_29_000001_translate_domain_schema_to_english.php');
    }

    private function id(int $number): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', $number);
    }

    private function snapshot(): array
    {
        $rows = [];
        foreach (DB::select('SELECT tablename FROM pg_tables WHERE schemaname = current_schema() ORDER BY tablename') as $table) {
            $name = str_replace('"', '""', $table->tablename);
            $rows[$table->tablename] = array_column(DB::select('SELECT to_jsonb(record)::text AS data FROM "'.$name.'" record ORDER BY data'), 'data');
        }

        return [
            'rows' => $rows,
            'constraints' => array_map(fn ($row) => (array) $row, DB::select(<<<'SQL'
                SELECT c.relname, co.conname, pg_get_constraintdef(co.oid) AS definition
                FROM pg_constraint co JOIN pg_class c ON c.oid = co.conrelid
                JOIN pg_namespace n ON n.oid = c.relnamespace
                WHERE n.nspname = current_schema() ORDER BY c.relname, co.conname
                SQL)),
            'indexes' => array_map(fn ($row) => (array) $row, DB::select('SELECT tablename, indexname, indexdef FROM pg_indexes WHERE schemaname = current_schema() ORDER BY tablename, indexname')),
        ];
    }
}
