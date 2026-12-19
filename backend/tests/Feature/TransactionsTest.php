<?php

namespace Tests\Feature;

use App\Domains\Transactions\Enums\ExpenseType;
use App\Domains\Transactions\Enums\TransactionDirection;
use App\Domains\Transactions\Models\MemberBalanceItem;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\RepositoryContract\TransactionsRepository;
use App\Domains\Transactions\Services\BalanceService;
use Closure;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class TransactionsTest extends TestCase
{
    use DatabaseTransactions;

    private string $actor;
    private string $apartment;
    private string $owner;
    private string $tenant;
    private object $identity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actor = (string) Str::uuid();
        $this->apartment = (string) Str::uuid();
        $this->owner = (string) Str::uuid();
        $this->tenant = (string) Str::uuid();
        DB::table('Users')->insert(['Id' => $this->actor, 'FullName' => 'Finance Admin', 'IsActive' => true,
            'CreatedAt' => now('UTC'), 'EmailConfirmed' => false, 'PhoneNumberConfirmed' => false,
            'TwoFactorEnabled' => false, 'LockoutEnabled' => false, 'AccessFailedCount' => 0]);
        DB::table('Apartments')->insert(['Id' => $this->apartment, 'Name' => 'Finance Test', 'HeatingType' => 'CentralHeating',
            'PaymentDueDay' => 15, 'IsActive' => true, 'CreatedAt' => now('UTC'), 'CreatedByUserId' => $this->actor]);
        DB::table('ApartmentUsers')->insert(['ApartmentId' => $this->apartment, 'UserId' => $this->actor, 'AddedAt' => now('UTC')]);
        foreach ([$this->owner => 'Owner', $this->tenant => 'Tenant'] as $id => $type) {
            DB::table('Members')->insert(['Id' => $id, 'ApartmentId' => $this->apartment, 'FirstName' => $type,
                'LastName' => 'Test', 'UnitNumber' => $type === 'Owner' ? '1' : '2',
                'PhoneNumber' => $type === 'Owner' ? '5551112233' : '5551112244', 'ResidentType' => $type,
                'IsActive' => true, 'CreatedAt' => now('UTC')]);
        }
        foreach (['Dues' => '1000.00', 'Fuel' => '500.00', 'BuildingRepairs' => '200.00', 'OtherExpenses' => '100.00'] as $category => $amount) {
            DB::table('ApartmentExpenseSettings')->insert(['Id' => (string) Str::uuid(), 'ApartmentId' => $this->apartment,
                'ExpenseType' => $category, 'DefaultAmount' => $amount, 'ChargeTenant' => true,
                'IsActive' => true, 'UpdatedAt' => now('UTC')]);
        }
        // Token verification is covered separately; retain real role middleware and apartment access checks.
        $this->identity = new class($this->actor)
        {
            public array $roles = ['Admin'];
            public function __construct(private readonly string $actor) {}
            public function handle(Request $request, Closure $next): mixed
            {
                $request->attributes->set('actorId', $this->actor);
                $request->attributes->set('roles', $this->roles);
                return $next($request);
            }
        };
        $this->app->instance($this->app['router']->getMiddleware()['bearer'], $this->identity);
    }

    public function test_unknown_enum_values_keep_validation_messages(): void
    {
        $this->postJson('/transactions', $this->movement(['expenseType' => 'Unknown', 'direction' => 'Unknown']))
            ->assertStatus(400)
            ->assertJsonPath('errors.ExpenseType.0', 'Invalid expense type.')
            ->assertJsonPath('errors.Direction.0', 'Invalid transaction direction.');
        $this->postJson('/transactions/accruals', [
            'apartmentId' => $this->apartment, 'year' => 2026, 'month' => 3, 'expenseTypes' => ['Unknown'],
        ])->assertStatus(400)->assertJsonFragment(['ExpenseTypes.0' => ['Invalid expense type.']]);
    }

    public function test_bulk_payment_delete_and_duplicate_period_contract(): void
    {
        $input = ['apartmentId' => $this->apartment, 'year' => 2026, 'month' => 3];
        $this->postJson('/transactions/accruals', $input)->assertOk()
            ->assertJsonPath('memberCount', 2)->assertJsonPath('createdRecordCount', 7)
            ->assertJsonPath('skippedRecordCount', 1)->assertJsonPath('totalAmount', 3400);
        $this->postJson('/transactions/accruals', $input)->assertOk()
            ->assertJsonPath('createdRecordCount', 0)->assertJsonPath('skippedRecordCount', 8)
            ->assertJsonPath('items', []);
        $payment = $this->postJson('/transactions', $this->movement(['amount' => 250]))
            ->assertCreated()->assertJsonPath('newBalance', 1550)->assertJsonMissingPath('dueDate');
        $id = $payment->json('transactionId');
        $payment->assertHeader('Location', '/transactions/'.$id);
        $this->deleteJson('/transactions/'.$id.'?apartmentId='.$this->apartment)->assertOk()
            ->assertJsonPath('newBalance', 1800)->assertJsonPath('balanceStatus', 'InDebt');
        $this->postJson('/transactions', $this->movement(['direction' => 'Accrual', 'periodYear' => 2026, 'periodMonth' => 3]))
            ->assertStatus(409)->assertJsonPath('code', 'transaction.accrual_exists');
        $this->getJson('/transactions?apartmentId='.$this->apartment.'&pageSize=1')->assertOk()
            ->assertJsonCount(1, 'page.items')->assertJsonPath('page.totalCount', 7)
            ->assertJsonPath('totalAccrual', 3400)->assertJsonPath('totalPayment', 0);
        $this->assertDatabaseHas('MemberBalances', ['MemberId' => $this->owner, 'Balance' => '1800.00', 'EarliestDueDate' => null]);
    }

    public function test_movement_list_keeps_scalar_values_and_orders_by_date_then_recording_time(): void
    {
        $repository = $this->app->make(TransactionsRepository::class);
        $ids = [];
        foreach ([
            ['2026-10-01', '2026-10-03 12:00:00+00'],
            ['2026-10-02', '2026-10-02 10:00:00+00'],
            ['2026-10-02', '2026-10-02 11:00:00+00'],
        ] as [$date, $recordedAt]) {
            $movement = $repository->createTransaction($this->actor, $this->movement(['transactionDate' => $date]));
            $ids[] = $movement['transactionId'];
            DB::table('Transactions')->where('Id', $movement['transactionId'])->update(['RecordedAt' => $recordedAt]);
        }

        $list = $repository->listTransactions($this->actor, [
            'apartmentId' => $this->apartment, 'memberId' => $this->owner,
            'startDate' => '2026-10-02', 'endDate' => '2026-10-02',
        ]);
        self::assertSame([$ids[2], $ids[1]], array_column($list['page']['items'], 'id'));
        self::assertSame(2, $list['page']['totalCount']);
        self::assertSame(50.0, $list['totalPayment']);
        self::assertSame(0.0, $list['totalAccrual']);
        $row = $list['page']['items'][0];
        self::assertSame('Dues', $row['expenseType']);
        self::assertSame('Payment', $row['direction']);
        self::assertSame(25.0, $row['amount']);
        self::assertSame('2026-10-02', $row['transactionDate']);
        self::assertSame('2026-10-02T11:00:00.000000Z', $row['recordedAt']);
        self::assertArrayNotHasKey('periodYear', $row);
    }

    public function test_persisted_deadlines_cover_today_undated_posts_and_settlement(): void
    {
        $today = now('UTC')->toDateString();
        $debt = $this->postJson('/transactions', $this->movement([
            'direction' => 'Accrual', 'periodYear' => 2026, 'periodMonth' => 4, 'amount' => 100, 'dueDate' => $today,
        ]))->assertCreated()->assertJsonPath('isOverdue', true);
        $this->assertDatabaseHas('MemberBalances', ['MemberId' => $this->owner, 'EarliestDueDate' => $today]);
        $this->getJson('/transactions/overdue-balances?apartmentId='.$this->apartment)->assertOk()
            ->assertJsonPath('0.memberId', $this->owner)->assertJsonPath('0.daysOverdue', 0);
        DB::table('MemberBalances')->where('MemberId', $this->owner)->update(['Balance' => '900.00', 'EarliestDueDate' => null]);
        $payment = $this->postJson('/transactions', $this->movement(['amount' => 25]))->assertCreated()
            ->assertJsonPath('newBalance', 75)->assertJsonPath('isOverdue', false);
        $this->assertDatabaseHas('MemberBalances', ['MemberId' => $this->owner, 'EarliestDueDate' => $today, 'Balance' => '75.00']);
        $this->postJson('/transactions', $this->movement(['amount' => 75]))->assertCreated()->assertJsonPath('newBalance', 0);
        $this->assertDatabaseHas('MemberBalances', ['MemberId' => $this->owner, 'EarliestDueDate' => null]);
        $this->getJson('/transactions/overdue-balances?apartmentId='.$this->apartment)->assertExactJson([]);
        $this->deleteJson('/transactions/'.$payment->json('transactionId').'?apartmentId='.$this->apartment)->assertOk();
        $this->assertDatabaseHas('MemberBalances', ['MemberId' => $this->owner, 'EarliestDueDate' => $today, 'Balance' => '25.00']);
        $this->deleteJson('/transactions/'.$debt->json('transactionId').'?apartmentId='.$this->apartment)->assertOk()
            ->assertJsonPath('balanceStatus', 'InCredit');
    }

    public function test_empty_categories_are_kept_and_manual_rules_do_not_apply_bulk_exemptions(): void
    {
        DB::table('Members')->where('Id', $this->tenant)->update(['IsActive' => false]);
        DB::table('Apartments')->where('Id', $this->apartment)->update(['HeatingType' => 'IndividualBoiler']);
        $movement = $this->postJson('/transactions', $this->movement([
            'memberId' => $this->tenant, 'expenseType' => 'BuildingRepairs', 'direction' => 'Accrual',
            'amount' => '1.005', 'periodYear' => 2026, 'periodMonth' => 5,
        ]))->assertCreated()->assertJsonPath('amount', 1.01)->assertJsonPath('newBalance', 1.01);
        $this->deleteJson('/transactions/'.$movement->json('transactionId').'?apartmentId='.$this->apartment)->assertOk();
        $this->assertDatabaseHas('MemberBalanceItems', ['MemberId' => $this->tenant, 'ExpenseType' => 'BuildingRepairs',
            'AccrualTotal' => '0.00', 'PaymentTotal' => '0.00', 'Balance' => '0.00']);
        $this->postJson('/transactions/accruals', ['apartmentId' => $this->apartment, 'year' => 2026, 'month' => 5,
            'expenseTypes' => ['Fuel', 'Fuel']])->assertOk()->assertJsonPath('memberCount', 1)
            ->assertJsonPath('createdRecordCount', 1)->assertJsonPath('totalAmount', 0)
            ->assertJsonPath('items.0.expenseType', 'Fuel');
        $this->assertDatabaseHas('Transactions', ['MemberId' => $this->owner, 'ExpenseType' => 'Fuel', 'Amount' => '0.00']);
    }

    public function test_validation_roles_scope_and_missing_records(): void
    {
        $this->postJson('/transactions', $this->movement(['amount' => 0]))->assertStatus(400)->assertJsonStructure(['errors' => ['Amount']]);
        $this->postJson('/transactions', $this->movement(['amount' => '1000000.00000000000000001']))->assertStatus(400);
        $this->postJson('/transactions', $this->movement(['direction' => 'Accrual']))->assertStatus(400)
            ->assertJsonStructure(['errors' => ['PeriodYear', 'PeriodMonth']]);
        $this->postJson('/transactions/accruals', ['apartmentId' => $this->apartment, 'year' => 2026, 'month' => 3,
            'expenseTypes' => []])->assertStatus(400)->assertJsonStructure(['errors' => ['ExpenseTypes']]);
        $this->postJson('/transactions', $this->movement(['memberId' => (string) Str::uuid()]))->assertNotFound()
            ->assertJsonPath('code', 'member.not_found');
        $this->deleteJson('/transactions/'.Str::uuid().'?apartmentId='.$this->apartment)->assertNotFound()
            ->assertJsonPath('code', 'transaction.not_found');
        $this->getJson('/transactions?apartmentId='.Str::uuid())->assertForbidden()->assertJsonPath('code', 'apartment.access_denied');
        $this->identity->roles = ['Auditor'];
        $this->postJson('/transactions', $this->movement())->assertForbidden();
        $this->getJson('/transactions?apartmentId='.$this->apartment.'&pageSize=0')->assertOk()->assertJsonPath('page.pageSize', 25);
        $this->getJson('/transactions?apartmentId='.$this->apartment.'&pageSize=501')->assertOk()->assertJsonPath('page.pageSize', 500);
        $this->identity->roles = ['Treasurer'];
        $this->postJson('/transactions', $this->movement())->assertCreated();
        DB::table('ApartmentExpenseSettings')->where('ApartmentId', $this->apartment)->update(['IsActive' => false]);
        $this->postJson('/transactions/accruals', ['apartmentId' => $this->apartment, 'year' => 2026, 'month' => 3])
            ->assertStatus(422)->assertJsonPath('code', 'accrual.no_items');
    }

    public function test_amount_limit_message_uses_us_dollars_and_limit_is_unchanged(): void
    {
        $response = $this->postJson('/transactions', $this->movement(['amount' => 1000000.01]))
            ->assertStatus(400)
            ->assertJsonPath('errors.Amount.0', 'The amount cannot exceed $1,000,000.');
        $this->assertStringNotContainsString('TRY', (string) json_encode($response->json('errors')));

        $this->postJson('/transactions', $this->movement(['amount' => 1000000]))
            ->assertCreated()->assertJsonPath('amount', 1000000);
    }

    public function test_raw_decimal_lexemes_and_case_insensitive_binding(): void
    {
        $json = '{"ApartmentId":"'.$this->apartment.'","MEMBERID":"'.$this->owner
            .'","ExpenseType":1,"Direction":2,"Amount":1.004999999999999999999}';
        $this->call('POST', '/transactions', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        ], $json)->assertCreated()->assertJsonPath('amount', 1)->assertJsonPath('newBalance', -1)
            ->assertJsonPath('expenseType', 'Dues')->assertJsonPath('direction', 'Payment');
    }


    public function test_ledger_and_balances_roll_back_together(): void
    {
        $this->app->instance(BalanceService::class, new class extends BalanceService
        {
            public function recalculate(string $memberId, string $apartmentId): string
            {
                parent::recalculate($memberId, $apartmentId);
                throw new RuntimeException('Balance failure after persistence');
            }
        });
        try {
            $this->app->make(TransactionsRepository::class)->createTransaction($this->actor, $this->movement());
            $this->fail('Expected the balance write failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Balance failure after persistence', $exception->getMessage());
        }
        $this->assertDatabaseMissing('Transactions', ['MemberId' => $this->owner]);
        $this->assertDatabaseMissing('MemberBalances', ['MemberId' => $this->owner]);
        $this->assertDatabaseMissing('MemberBalanceItems', ['MemberId' => $this->owner]);
    }

    private function movement(array $overrides = []): array
    {
        return array_replace(['apartmentId' => $this->apartment, 'memberId' => $this->owner,
            'expenseType' => 'Dues', 'direction' => 'Payment', 'amount' => 25], $overrides);
    }
}
