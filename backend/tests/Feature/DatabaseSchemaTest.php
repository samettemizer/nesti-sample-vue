<?php

namespace Tests\Feature;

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

    public function test_schema_preserves_the_english_postgresql_contract(): void
    {
        DB::unprepared(file_get_contents(base_path('scripts/schema-contract.sql')));
        $this->assertSame('fuat_laravel_test', DB::selectOne('SELECT current_database() AS name')->name);
    }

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
        $this->assertTrue(app(\App\Domains\Authentication\Services\IdentityPassword::class)->verify('TestPassword123!', $user->PasswordHash));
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
}
