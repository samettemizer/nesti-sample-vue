<?php

namespace Tests\Feature;

use App\Domains\Apartments\Enums\Currency;
use App\Domains\Apartments\Enums\HeatingType;
use App\Domains\Apartments\Http\Requests\CreateApartmentRequest;
use App\Domains\Apartments\Http\Requests\UpdateExpenseSettingsRequest;
use App\Domains\Apartments\Models\Apartment;
use App\Domains\Apartments\Models\ApartmentExpenseSetting;
use App\Domains\Apartments\RepositoryContract\ApartmentsRepository;
use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\Services\TokenService;
use App\Domains\Transactions\Enums\ExpenseType;
use Database\Factories\ApartmentFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApartmentsTest extends TestCase
{
    use DatabaseTransactions;

    private ApartmentsRepository $repository;
    private string $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = $this->app->make(ApartmentsRepository::class);
        $this->actor = (string) Str::uuid();
        DB::table('Users')->insert([
            'Id' => $this->actor, 'FullName' => 'Apartment test', 'IsActive' => true, 'CreatedAt' => now(),
            'EmailConfirmed' => false, 'PhoneNumberConfirmed' => false, 'TwoFactorEnabled' => false,
            'LockoutEnabled' => false, 'AccessFailedCount' => 0,
        ]);
    }

    public function test_all_http_operations_and_role_validation_contracts(): void
    {
        $tokens = $this->app->make(TokenService::class);
        $user = User::findOrFail($this->actor);
        $admin = $tokens->generate($user, ['Admin'])['accessToken'];
        $this->withToken($admin);
        $input = ['name' => 'HTTP apartment', 'heatingType' => 'CentralHeating', 'paymentDueDay' => 10];
        $created = $this->postJson('/apartments', $input)->assertCreated();
        $id = $created->json('id');
        $created->assertHeader('Location', '/apartments/'.$id);
        $this->getJson('/apartments')->assertOk()->assertJsonPath('0.id', $id);
        $this->getJson('/apartments/'.$id)->assertOk()->assertJsonPath('memberCount', 0);
        $this->getJson('/apartments/'.$id.'/expense-settings')->assertOk()->assertJsonCount(4, 'items');
        $this->putJson('/apartments/'.$id, $input + ['isActive' => false])
            ->assertOk()->assertJsonPath('isActive', false);
        $this->putJson('/apartments/'.$id.'/expense-settings', ['items' => [
            ['expenseType' => 'Dues', 'defaultAmount' => 10, 'chargeTenant' => true, 'isActive' => true],
        ]])->assertOk()->assertJsonCount(4, 'items');
        $this->postJson('/apartments', $input)->assertStatus(409)->assertJsonPath('code', 'apartment.duplicate_name');
        $this->postJson('/apartments', array_replace($input, ['name' => '']))->assertStatus(400)->assertJsonStructure(['errors' => ['Name']]);
        $this->getJson('/apartments/'.Str::uuid())->assertStatus(403)->assertJsonPath('code', 'apartment.access_denied');
        $this->withToken($tokens->generate($user, ['Auditor'])['accessToken']);
        $this->getJson('/apartments/'.$id)->assertOk();
        $this->postJson('/apartments', $input)->assertForbidden();
        $this->putJson('/apartments/'.$id, $input)->assertForbidden();
        $this->putJson('/apartments/'.$id.'/expense-settings', ['items' => []])->assertForbidden();
    }

    public function test_enum_inputs_normalize_and_preserve_validation_messages(): void
    {
        $user = User::findOrFail($this->actor);
        $this->withToken($this->app->make(TokenService::class)->generate($user, ['Admin'])['accessToken']);
        foreach ([1, '1', 'cEnTrAlHeAtInG'] as $index => $heating) {
            $created = $this->postJson('/apartments', [
                'name' => 'Enum apartment '.$index, 'heatingType' => $heating, 'paymentDueDay' => 10,
            ])->assertCreated()->assertJsonPath('heatingType', 'CentralHeating');
            $id = $created->json('id');
            $response = $this->putJson('/apartments/'.$id.'/expense-settings', ['items' => [
                ['expenseType' => 1], ['expenseType' => '2'], ['expenseType' => 'bUiLdInGrEpAiRs'], ['expenseType' => 'otherexpenses'],
            ]])->assertOk();
            self::assertSame(['BuildingRepairs', 'Dues', 'Fuel', 'OtherExpenses'], array_column($response->json('items'), 'expenseType'));
        }
        $this->postJson('/apartments', [
            'name' => 'Invalid enum', 'heatingType' => 'Unknown', 'paymentDueDay' => 10,
        ])->assertStatus(400)->assertJsonPath('errors.HeatingType.0', 'Invalid heating type.');
        $this->putJson('/apartments/'.$id.'/expense-settings', ['items' => [['expenseType' => 'Unknown']]])
            ->assertStatus(400)->assertJsonFragment(['Items.0.ExpenseType' => ['Invalid expense type.']]);
        $this->putJson('/apartments/'.$id.'/expense-settings', ['items' => [['expenseType' => 1], ['expenseType' => 'dues']]])
            ->assertStatus(400)->assertJsonPath('errors.Items.0', 'The same expense type cannot be submitted more than once.');
    }

    public function test_currency_is_saved_returned_updated_and_validated(): void
    {
        $tokens = $this->app->make(TokenService::class);
        $user = User::findOrFail($this->actor);
        $this->withToken($tokens->generate($user, ['Admin'])['accessToken']);
        $base = ['heatingType' => 'CentralHeating', 'paymentDueDay' => 10];

        $dollarId = $this->postJson('/apartments', $base + ['name' => 'Dollar apartment'])
            ->assertCreated()->assertJsonPath('currency', 'USD')->json('id');
        self::assertSame('USD', DB::table('Apartments')->where('Id', $dollarId)->value('Currency'));

        $euroId = $this->postJson('/apartments', $base + ['name' => 'Euro apartment', 'currency' => 'EUR'])
            ->assertCreated()->assertJsonPath('currency', 'EUR')->json('id');
        self::assertSame(Currency::Euro, Apartment::findOrFail($euroId)->Currency);
        $this->getJson('/apartments/'.$euroId)->assertOk()->assertJsonPath('currency', 'EUR');

        $this->putJson('/apartments/'.$euroId, $base + ['name' => 'Euro apartment', 'currency' => 'GBP'])
            ->assertOk()->assertJsonPath('currency', 'GBP');
        $this->getJson('/apartments/'.$euroId)->assertOk()->assertJsonPath('currency', 'GBP');

        $this->putJson('/apartments/'.$euroId, $base + ['name' => 'Euro apartment'])
            ->assertOk()->assertJsonPath('currency', 'GBP');
        self::assertSame('GBP', DB::table('Apartments')->where('Id', $euroId)->value('Currency'));

        $currencies = array_column($this->getJson('/apartments')->assertOk()->json(), 'currency', 'id');
        self::assertSame('USD', $currencies[$dollarId]);
        self::assertSame('GBP', $currencies[$euroId]);

        foreach (['JPY', 'eur'] as $invalid) {
            $this->postJson('/apartments', $base + ['name' => 'Invalid '.$invalid, 'currency' => $invalid])
                ->assertStatus(400)->assertJsonPath('errors.Currency.0', 'Invalid currency.');
            $this->putJson('/apartments/'.$dollarId, $base + ['name' => 'Dollar apartment', 'currency' => $invalid])
                ->assertStatus(400)->assertJsonPath('errors.Currency.0', 'Invalid currency.');
        }
        self::assertSame('USD', DB::table('Apartments')->where('Id', $dollarId)->value('Currency'));

        $this->withToken($tokens->generate($user, ['Auditor'])['accessToken']);
        $this->postJson('/apartments', $base + ['name' => 'Auditor apartment', 'currency' => 'EUR'])->assertForbidden();
        $this->putJson('/apartments/'.$dollarId, $base + ['name' => 'Dollar apartment', 'currency' => 'EUR'])->assertForbidden();
        self::assertSame('USD', DB::table('Apartments')->where('Id', $dollarId)->value('Currency'));
    }

    public function test_apartments_without_a_currency_default_to_us_dollars(): void
    {
        $id = (string) Str::uuid();
        DB::table('Apartments')->insert([
            'Id' => $id, 'Name' => 'Legacy apartment '.$id, 'HeatingType' => 'CentralHeating',
            'PaymentDueDay' => 1, 'IsActive' => true, 'CreatedAt' => now(), 'CreatedByUserId' => $this->actor,
        ]);
        self::assertSame('USD', DB::table('Apartments')->where('Id', $id)->value('Currency'));
        self::assertSame(Currency::UsDollar, Apartment::findOrFail($id)->Currency);

        $factory = ApartmentFactory::new()->create(['CreatedByUserId' => $this->actor]);
        self::assertSame(Currency::UsDollar, $factory->fresh()->Currency);
    }

    private function create(array $input = []): array
    {
        return $this->repository->createApartment($this->actor, $input + [
            'name' => ' Test apartment ', 'heatingType' => 'CentralHeating', 'paymentDueDay' => 15,
            'expenseAmounts' => ['dues' => '1.005', 'fuel' => 900],
        ]);
    }

    public function test_create_grants_access_and_creates_four_rounded_settings(): void
    {
        $apartment = $this->create();
        self::assertSame('Test apartment', $apartment['name']);
        self::assertSame('CentralHeating', $apartment['heatingType']);
        $model = Apartment::with('expenseSettings')->findOrFail($apartment['id']);
        self::assertSame(HeatingType::CentralHeating, $model->HeatingType);
        self::assertSame('CentralHeating', $model->getRawOriginal('HeatingType'));
        self::assertSame(ExpenseType::BuildingRepairs, $model->expenseSettings->first()->ExpenseType);
        self::assertSame('BuildingRepairs', $model->expenseSettings->first()->getRawOriginal('ExpenseType'));
        $settings = $this->repository->getExpenseSettings($this->actor, ['apartmentId' => $apartment['id']]);
        self::assertCount(4, $settings['items']);
        $items = array_column($settings['items'], null, 'expenseType');
        self::assertSame(1.01, $items['Dues']['defaultAmount']);
        self::assertFalse($items['BuildingRepairs']['chargeTenant']);
        self::assertTrue($items['OtherExpenses']['isActive']);
        self::assertArrayHasKey('updatedAt', $items['Dues']);
        $detail = $this->repository->getApartment($this->actor, ['apartmentId' => $apartment['id']]);
        self::assertArrayNotHasKey('address', $detail);
        self::assertArrayNotHasKey('totalCredit', $detail);
        self::assertArrayNotHasKey('updatedAt', $detail['expenseSettings'][0]);
    }

    public function test_model_onboarding_consumes_transient_context_once_and_preserves_later_changes(): void
    {
        $apartment = ApartmentFactory::new()->make(['CreatedByUserId' => $this->actor]);
        $apartment->initialExpenseAmounts = ['dues' => '1.005', 'fuel' => 900];
        self::assertArrayNotHasKey('initialExpenseAmounts', $apartment->toArray());
        $apartment->saveOrFail();

        self::assertNull($apartment->initialExpenseAmounts);
        self::assertArrayNotHasKey('initialExpenseAmounts', $apartment->getAttributes());
        $grant = DB::table('ApartmentUsers')->where('ApartmentId', $apartment->Id)->sole();
        self::assertSame($this->actor, $grant->UserId);
        self::assertTrue($apartment->fresh()->CreatedAt->equalTo($grant->AddedAt));
        $settings = $apartment->expenseSettings()->get();
        self::assertCount(4, $settings);
        self::assertSame('1.01', $settings->firstWhere('ExpenseType', ExpenseType::Dues)->DefaultAmount);
        self::assertFalse($settings->firstWhere('ExpenseType', ExpenseType::BuildingRepairs)->ChargeTenant);
        foreach ($settings as $setting) {
            self::assertTrue($apartment->fresh()->CreatedAt->equalTo($setting->UpdatedAt));
        }

        $settings->firstWhere('ExpenseType', ExpenseType::Dues)->update([
            'DefaultAmount' => '55.00', 'ChargeTenant' => false, 'IsActive' => false,
        ]);
        DB::table('ApartmentUsers')->where('ApartmentId', $apartment->Id)->delete();
        $before = $apartment->expenseSettings()->get()->toArray();
        $apartment->Name = 'Renamed without onboarding';
        $apartment->save();
        self::assertSame($before, $apartment->expenseSettings()->get()->toArray());
        self::assertSame(0, DB::table('ApartmentUsers')->where('ApartmentId', $apartment->Id)->count());
    }

    public function test_onboarding_context_does_not_leak_to_other_models_or_factory_creation(): void
    {
        $this->create();
        $generic = ApartmentFactory::new()->create(['CreatedByUserId' => $this->actor]);
        self::assertNull($generic->initialExpenseAmounts);
        self::assertSame(0, $generic->expenseSettings()->count());
        self::assertSame(0, DB::table('ApartmentUsers')->where('ApartmentId', $generic->Id)->count());

        $onboarded = ApartmentFactory::new()->make(['CreatedByUserId' => $this->actor]);
        $onboarded->initialExpenseAmounts = [];
        $onboarded->saveOrFail();
        self::assertNull($onboarded->initialExpenseAmounts);
        self::assertSame(4, $onboarded->expenseSettings()->count());
        self::assertSame(0, $onboarded->expenseSettings()->where('DefaultAmount', '<>', 0)->count());
        self::assertSame(1, DB::table('ApartmentUsers')->where('ApartmentId', $onboarded->Id)->count());
    }

    public function test_expense_insert_failure_rolls_back_apartment_grant_and_earlier_settings(): void
    {
        $tables = ['Apartments', 'ApartmentUsers', 'ApartmentExpenseSettings'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->count();
        }
        try {
            $this->create(['expenseAmounts' => [
                'dues' => 10, 'fuel' => 20, 'buildingRepairs' => '1000000000000000000',
            ]]);
            self::fail('An overflowing expense must fail its database insert.');
        } catch (QueryException $exception) {
            self::assertSame('22003', $exception->errorInfo[0]);
        }
        foreach ($tables as $table) {
            self::assertSame($before[$table], DB::table($table)->count(), $table);
        }
    }

    public function test_renovation_setting_cannot_charge_tenants_on_model_create_or_update(): void
    {
        $apartment = ApartmentFactory::new()->create();
        $setting = $apartment->expenseSettings()->create([
            'ExpenseType' => ExpenseType::BuildingRepairs, 'DefaultAmount' => '10.00',
            'ChargeTenant' => true, 'IsActive' => true, 'UpdatedAt' => now('UTC'),
        ]);
        self::assertFalse($setting->ChargeTenant);
        self::assertFalse($setting->fresh()->ChargeTenant);

        $setting->fill(['ChargeTenant' => true, 'DefaultAmount' => '20.00'])->save();
        self::assertFalse($setting->ChargeTenant);
        self::assertFalse($setting->fresh()->ChargeTenant);
        self::assertSame('20.00', $setting->fresh()->DefaultAmount);
    }

    public function test_tenant_charge_choice_is_preserved_except_when_changing_to_renovation(): void
    {
        $apartment = ApartmentFactory::new()->create();
        $setting = $apartment->expenseSettings()->create([
            'ExpenseType' => ExpenseType::Dues, 'DefaultAmount' => '10.00',
            'ChargeTenant' => false, 'IsActive' => true, 'UpdatedAt' => now('UTC'),
        ]);
        self::assertFalse($setting->fresh()->ChargeTenant);
        $setting->update(['ChargeTenant' => true]);
        self::assertTrue($setting->fresh()->ChargeTenant);

        $setting->update(['ExpenseType' => ExpenseType::BuildingRepairs]);
        self::assertFalse($setting->fresh()->ChargeTenant);
        $setting->update(['ExpenseType' => ExpenseType::Dues, 'ChargeTenant' => true]);
        self::assertTrue($setting->fresh()->ChargeTenant);
    }

    public function test_expense_setting_observer_preserves_transaction_rollback(): void
    {
        $apartment = $this->create();
        $setting = ApartmentExpenseSetting::where('ApartmentId', $apartment['id'])
            ->where('ExpenseType', ExpenseType::BuildingRepairs)->firstOrFail();
        $before = $setting->getRawOriginal();
        try {
            DB::transaction(function () use ($apartment): void {
                $this->repository->updateExpenseSettings($this->actor, [
                    'apartmentId' => $apartment['id'],
                    'items' => [[
                        'expenseType' => 'BuildingRepairs', 'defaultAmount' => 99,
                        'chargeTenant' => true, 'isActive' => false,
                    ]],
                ]);
                throw new \RuntimeException('Rollback expense setting.');
            });
        } catch (\RuntimeException $exception) {
            self::assertSame('Rollback expense setting.', $exception->getMessage());
        }
        self::assertSame($before, $setting->fresh()->getRawOriginal());
    }

    public function test_individual_heating_zeroes_fuel_and_partial_settings_preserve_other_categories(): void
    {
        $apartment = $this->create();
        $input = ['apartmentId' => $apartment['id'], 'name' => 'Renamed', 'heatingType' => 'IndividualBoiler', 'paymentDueDay' => 20, 'isActive' => false];
        self::assertTrue($this->repository->updateApartment($this->actor, $input)['fuelAmountReset']);
        self::assertFalse($this->repository->updateApartment($this->actor, $input)['fuelAmountReset']);
        $settings = $this->repository->updateExpenseSettings($this->actor, ['apartmentId' => $apartment['id'], 'items' => [
            ['expenseType' => 'Fuel', 'defaultAmount' => 999, 'chargeTenant' => true, 'isActive' => true],
            ['expenseType' => 'BuildingRepairs', 'defaultAmount' => '20.005', 'chargeTenant' => true, 'isActive' => false],
        ]]);
        $items = array_column($settings['items'], null, 'expenseType');
        self::assertCount(4, $items);
        self::assertSame(0.0, $items['Fuel']['defaultAmount']);
        self::assertSame(20.01, $items['BuildingRepairs']['defaultAmount']);
        self::assertFalse($items['BuildingRepairs']['chargeTenant']);
        self::assertSame(1.01, $items['Dues']['defaultAmount']);
        self::assertFalse($this->repository->listApartments($this->actor, [])[0]['isActive']);
        $individual = $this->create(['name' => 'Individual', 'heatingType' => 'IndividualBoiler']);
        $settings = $this->repository->getExpenseSettings($this->actor, ['apartmentId' => $individual['id']]);
        self::assertSame(0.0, array_column($settings['items'], 'defaultAmount', 'expenseType')['Fuel']);
    }

    public function test_scope_and_duplicate_conflict_are_preserved(): void
    {
        $apartment = $this->create();
        try {
            $this->create();
            self::fail('Duplicate name must conflict.');
        } catch (HttpResponseException $error) {
            self::assertSame(409, $error->getResponse()->getStatusCode());
            self::assertSame('apartment.duplicate_name', json_decode($error->getResponse()->getContent(), true)['code']);
        }
        $other = (string) Str::uuid();
        self::assertSame([], $this->repository->listApartments($other, []));
        foreach (['getApartment', 'getExpenseSettings', 'updateApartment', 'updateExpenseSettings'] as $operation) {
            try {
                $this->repository->$operation($other, ['apartmentId' => $apartment['id']]);
                self::fail('Unscoped operation must fail.');
            } catch (HttpResponseException $error) {
                self::assertSame(403, $error->getResponse()->getStatusCode());
            }
        }
    }

    public function test_summary_counts_only_active_members_but_includes_inactive_balances(): void
    {
        $apartment = $this->create();
        foreach ([[true, '100.10'], [false, '20.20'], [false, '-7.30']] as $index => [$active, $balance]) {
            $member = (string) Str::uuid();
            DB::table('Members')->insert(['Id' => $member, 'ApartmentId' => $apartment['id'], 'FirstName' => 'Test', 'LastName' => 'Member',
                'UnitNumber' => (string) ($index + 1), 'PhoneNumber' => '532123456'.$index, 'ResidentType' => 'Owner', 'IsActive' => $active, 'CreatedAt' => now()]);
            DB::table('MemberBalances')->insert(['MemberId' => $member, 'ApartmentId' => $apartment['id'], 'AccrualTotal' => 0,
                'PaymentTotal' => 0, 'Balance' => $balance, 'UpdatedAt' => now()]);
        }
        $row = $this->repository->listApartments($this->actor, [])[0];
        self::assertSame(1, $row['memberCount']);
        self::assertSame(120.3, $row['totalDebt']);
        self::assertSame(7.3, $row['totalCredit']);
    }

    public function test_validation_preserves_strict_phone_and_distinct_partial_expenses(): void
    {
        $request = new CreateApartmentRequest;
        $input = ['name' => 'Test', 'heatingType' => 'CentralHeating', 'paymentDueDay' => 1, 'expenseAmounts' => ['dues' => 1000001]];
        self::assertTrue(Validator::make($input, $request->rules(), $request->messages())->passes());
        foreach (['05321234567', '+905321234567', '532 123 4567'] as $phone) {
            self::assertTrue(Validator::make($input + ['whatsAppNumber' => $phone], $request->rules(), $request->messages())->fails());
        }
        $request = new UpdateExpenseSettingsRequest;
        $validator = Validator::make(['items' => [
            ['expenseType' => 'Dues', 'defaultAmount' => 1000001], ['expenseType' => 'Dues', 'defaultAmount' => -1],
        ]], $request->rules(), $request->messages());
        self::assertTrue($validator->fails());
        self::assertSame('The same expense type cannot be submitted more than once.', $validator->errors()->first('items'));
        self::assertSame('Amount is larger than expected.', $validator->errors()->first('items.0.defaultAmount'));
    }
}
