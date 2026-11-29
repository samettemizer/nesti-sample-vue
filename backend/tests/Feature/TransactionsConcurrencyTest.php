<?php

namespace Tests\Feature;

use App\Domains\Transactions\RepositoryContract\TransactionsRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\RunsConcurrentPostgres;
use Tests\TestCase;

class TransactionsConcurrencyTest extends TestCase
{
    use RunsConcurrentPostgres;

    private ?string $actor = null;
    private ?string $apartment = null;
    private string $owner;
    private string $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(0, DB::transactionLevel(), 'Concurrency fixtures must be visible to independent PostgreSQL sessions.');
        $this->actor = (string) Str::uuid();
        $this->apartment = (string) Str::uuid();
        $members = [(string) Str::uuid(), (string) Str::uuid()];
        sort($members, SORT_STRING);
        [$this->owner, $this->tenant] = $members;

        DB::transaction(function (): void {
            DB::table('Users')->insert([
                'Id' => $this->actor, 'FullName' => 'Concurrent Finance Admin', 'IsActive' => true,
                'CreatedAt' => now('UTC'), 'EmailConfirmed' => false, 'PhoneNumberConfirmed' => false,
                'TwoFactorEnabled' => false, 'LockoutEnabled' => false, 'AccessFailedCount' => 0,
            ]);
            DB::table('Apartments')->insert([
                'Id' => $this->apartment, 'Name' => 'Concurrent Finance Test', 'HeatingType' => 'CentralHeating',
                'PaymentDueDay' => 15, 'IsActive' => true, 'CreatedAt' => now('UTC'), 'CreatedByUserId' => $this->actor,
            ]);
            DB::table('ApartmentUsers')->insert(['ApartmentId' => $this->apartment, 'UserId' => $this->actor, 'AddedAt' => now('UTC')]);
            // Physical insertion order opposes UUID lock order, exposing unordered bulk/manual deadlocks.
            foreach ([$this->tenant => 'Tenant', $this->owner => 'Owner'] as $id => $type) {
                DB::table('Members')->insert([
                    'Id' => $id, 'ApartmentId' => $this->apartment, 'FirstName' => $type, 'LastName' => 'Concurrency',
                    'UnitNumber' => $type === 'Owner' ? '1' : '2', 'PhoneNumber' => $type === 'Owner' ? '5552221100' : '5552221101',
                    'ResidentType' => $type, 'IsActive' => true, 'CreatedAt' => now('UTC'),
                ]);
            }
            foreach (['Dues' => '1000.00', 'Fuel' => '500.00', 'BuildingRepairs' => '200.00', 'OtherExpenses' => '100.00'] as $category => $amount) {
                DB::table('ApartmentExpenseSettings')->insert([
                    'Id' => (string) Str::uuid(), 'ApartmentId' => $this->apartment, 'ExpenseType' => $category,
                    'DefaultAmount' => $amount, 'ChargeTenant' => true, 'IsActive' => true, 'UpdatedAt' => now('UTC'),
                ]);
            }
        });
    }

    protected function tearDown(): void
    {
        try {
            if ($this->app !== null && $this->actor !== null) {
                while (DB::transactionLevel() > 0) {
                    DB::rollBack();
                }
                DB::transaction(function (): void {
                    DB::table('Apartments')->where('Id', $this->apartment)->delete();
                    DB::table('Users')->where('Id', $this->actor)->delete();
                });
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_simultaneous_payments_preserve_both_exact_ledger_and_balance_updates(): void
    {
        $this->repository()->createTransaction($this->actor, [
            'apartmentId' => $this->apartment, 'memberId' => $this->owner, 'expenseType' => 'Dues',
            'direction' => 'Accrual', 'amount' => '100.00', 'periodYear' => 2026, 'periodMonth' => 1,
            'dueDate' => now('UTC')->toDateString(),
        ]);

        $results = $this->runConcurrentPostgres([
            fn () => $this->repository()->createTransaction($this->actor, $this->payment($this->owner, '10.01')),
            fn () => $this->repository()->createTransaction($this->actor, $this->payment($this->owner, '20.02')),
        ], fn () => $this->lockFirstMember());

        $this->assertCount(2, array_unique(array_column($results, 'transactionId')));
        $this->assertSame(3, DB::table('Transactions')->where('MemberId', $this->owner)->count());
        $this->assertSame('30.03', (string) DB::table('Transactions')->where('MemberId', $this->owner)->where('Direction', 'Payment')->sum('Amount'));
        $this->assertDatabaseHas('MemberBalances', [
            'MemberId' => $this->owner, 'AccrualTotal' => '100.00', 'PaymentTotal' => '30.03',
            'Balance' => '69.97', 'EarliestDueDate' => now('UTC')->toDateString(),
        ]);
        $this->assertDatabaseHas('MemberBalanceItems', [
            'MemberId' => $this->owner, 'ExpenseType' => 'Dues', 'AccrualTotal' => '100.00', 'PaymentTotal' => '30.03', 'Balance' => '69.97',
        ]);
    }

    public function test_simultaneous_same_period_bulk_requests_create_each_assessment_once(): void
    {
        $input = ['apartmentId' => $this->apartment, 'year' => 2026, 'month' => 2, 'dueDate' => now('UTC')->toDateString()];
        $results = $this->runConcurrentPostgres([
            fn () => $this->repository()->createAccrual($this->actor, $input),
            fn () => $this->repository()->createAccrual($this->actor, $input),
        ], fn () => $this->lockFirstMember());

        $created = array_column($results, 'createdRecordCount');
        sort($created);
        $this->assertSame([0, 7], $created);
        $skipped = array_column($results, 'skippedRecordCount');
        sort($skipped);
        $this->assertSame([1, 8], $skipped);
        $this->assertSame(7, DB::table('Transactions')->where('ApartmentId', $this->apartment)->count());
        $this->assertSame('3400.00', (string) DB::table('Transactions')->where('ApartmentId', $this->apartment)->sum('Amount'));
        $duplicates = DB::table('Transactions')->where('ApartmentId', $this->apartment)
            ->groupBy('MemberId', 'ExpenseType', 'PeriodYear', 'PeriodMonth')->havingRaw('COUNT(*) > 1')->get(['MemberId']);
        $this->assertCount(0, $duplicates);
        $this->assertSame(7, DB::table('MemberBalanceItems')->where('ApartmentId', $this->apartment)->count());
        $this->assertDatabaseHas('MemberBalances', ['MemberId' => $this->owner, 'Balance' => '1800.00', 'EarliestDueDate' => $input['dueDate']]);
        $this->assertDatabaseHas('MemberBalances', ['MemberId' => $this->tenant, 'Balance' => '1600.00', 'EarliestDueDate' => $input['dueDate']]);
    }

    public function test_bulk_and_ordered_multi_member_payments_finish_without_deadlock_or_lost_updates(): void
    {
        $results = $this->runConcurrentPostgres([
            fn () => DB::transaction(function (): array {
                $results = [];
                foreach ([$this->owner, $this->tenant] as $memberId) {
                    $results[] = $this->repository()->createTransaction($this->actor, $this->payment($memberId, '1.25'));
                }
                return $results;
            }),
            fn () => $this->repository()->createAccrual($this->actor, [
                'apartmentId' => $this->apartment, 'year' => 2026, 'month' => 3,
            ]),
        ], fn () => $this->lockFirstMember());

        $this->assertCount(2, $results[0]);
        $this->assertSame(7, $results[1]['createdRecordCount']);
        $this->assertSame(9, DB::table('Transactions')->where('ApartmentId', $this->apartment)->count());
        $this->assertDatabaseHas('MemberBalances', ['MemberId' => $this->owner, 'AccrualTotal' => '1800.00', 'PaymentTotal' => '1.25', 'Balance' => '1798.75']);
        $this->assertDatabaseHas('MemberBalances', ['MemberId' => $this->tenant, 'AccrualTotal' => '1600.00', 'PaymentTotal' => '1.25', 'Balance' => '1598.75']);
        foreach ([$this->owner, $this->tenant] as $memberId) {
            $this->assertDatabaseHas('MemberBalanceItems', ['MemberId' => $memberId, 'ExpenseType' => 'Dues',
                'AccrualTotal' => '1000.00', 'PaymentTotal' => '1.25', 'Balance' => '998.75']);
        }
    }

    private function repository(): TransactionsRepository
    {
        return $this->app->make(TransactionsRepository::class);
    }

    private function payment(string $memberId, string $amount): array
    {
        return ['apartmentId' => $this->apartment, 'memberId' => $memberId, 'expenseType' => 'Dues', 'direction' => 'Payment', 'amount' => $amount];
    }

    private function lockFirstMember(): void
    {
        DB::table('Members')->where('Id', $this->owner)->lockForUpdate()->firstOrFail();
    }
}
