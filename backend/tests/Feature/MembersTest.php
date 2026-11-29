<?php

namespace Tests\Feature;

use App\Domains\Apartments\RepositoryContract\ApartmentsRepository;
use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\Services\TokenService;
use App\Domains\Members\Enums\ResidentType;
use App\Domains\Members\Models\Member;
use App\Domains\Members\RepositoryContract\MembersRepository;
use App\Domains\Members\Services\MemberExportService;
use Database\Factories\MemberFactory;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class MembersTest extends TestCase
{
    use DatabaseTransactions;

    private MembersRepository $members;
    private string $actor;
    private string $apartment;
    private int $phoneSequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->members = $this->app->make(MembersRepository::class);
        $this->actor = (string) Str::uuid();
        DB::table('Users')->insert([
            'Id' => $this->actor, 'FullName' => 'Members test', 'IsActive' => true, 'CreatedAt' => now(),
            'EmailConfirmed' => false, 'PhoneNumberConfirmed' => false, 'TwoFactorEnabled' => false,
            'LockoutEnabled' => false, 'AccessFailedCount' => 0,
        ]);
        $this->apartment = $this->app->make(ApartmentsRepository::class)->createApartment($this->actor, [
            'name' => 'Member test '.Str::uuid(), 'heatingType' => 'CentralHeating', 'paymentDueDay' => 15,
        ])['id'];
    }

    private function input(array $overrides = []): array
    {
        return $overrides + ['apartmentId' => $this->apartment, 'firstName' => ' Alex ', 'lastName' => ' Reed ',
            'unitNumber' => '1', 'phoneNumber' => '532'.str_pad((string) ++$this->phoneSequence, 7, '0', STR_PAD_LEFT), 'residentType' => 'Owner'];
    }

    private function balance(string $member, string $amount): void
    {
        DB::table('MemberBalances')->where('MemberId', $member)->update([
            'AccrualTotal' => bccomp($amount, '0', 2) > 0 ? $amount : '0.00',
            'PaymentTotal' => bccomp($amount, '0', 2) < 0 ? bcmul($amount, '-1', 2) : '0.00',
            'Balance' => $amount,
        ]);
    }

    public function test_all_http_operations_normalization_validation_and_role_scope(): void
    {
        $tokens = $this->app->make(TokenService::class);
        $user = User::findOrFail($this->actor);
        $this->withToken($tokens->generate($user, ['Admin'])['accessToken']);
        $input = $this->input(['phoneNumber' => '+90 (0532) 123-45-67']);
        $created = $this->postJson('/members', $input)->assertCreated()->assertJsonPath('phoneNumber', '5321234567')->assertJsonPath('firstName', 'Alex');
        $id = $created->json('id');
        $created->assertHeader('Location', '/members/'.$id);
        $query = '?apartmentId='.$this->apartment;
        $this->getJson('/members'.$query.'&activeOnly=true')->assertOk()->assertJsonPath('page.items.0.id', $id)->assertJsonPath('page.totalCount', 1);
        $this->getJson('/members/'.$id.$query)->assertOk()->assertJsonPath('items', [])->assertJsonPath('recentTransactions', [])->assertJsonMissingPath('email');
        $this->putJson('/members/'.$id, array_replace($input, ['isActive' => true, 'residentType' => 'Tenant', 'ownerFullName' => ' Owner ', 'ownerPhoneNumber' => '05329998877']))
            ->assertOk()->assertJsonPath('ownerFullName', 'Owner')->assertJsonPath('ownerPhoneNumber', '5329998877');
        $export = $this->withHeader('Origin', 'http://localhost:5174')->get('/members/export'.$query.'&format=XLSX')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        self::assertStringContainsString('attachment; filename="member-list-', $export->headers->get('Content-Disposition'));
        self::assertStringContainsString('content-disposition', strtolower($export->headers->get('Access-Control-Expose-Headers')));
        $this->get('/members/export'.$query.'&format=pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->getJson('/members/export'.$query.'&format=csv')->assertStatus(400)->assertJsonPath('code', 'export.invalid_format');
        $this->deleteJson('/members/'.$id.$query)->assertOk()->assertJsonPath('isActive', false);
        $updatedAt = DB::table('Members')->where('Id', $id)->value('UpdatedAt');
        $this->deleteJson('/members/'.$id.$query)->assertOk();
        self::assertSame($updatedAt, DB::table('Members')->where('Id', $id)->value('UpdatedAt'));
        $this->postJson('/members', $input)->assertStatus(409)->assertJsonPath('code', 'member.phone_registered');
        $this->postJson('/members', $this->input(['firstName' => '', 'residentType' => 'Tenant', 'phoneNumber' => '123']))
            ->assertStatus(400)->assertJsonStructure(['errors' => ['FirstName', 'PhoneNumber', 'OwnerFullName']]);
        $this->getJson('/members/'.$id.'?apartmentId='.Str::uuid())->assertForbidden()->assertJsonPath('code', 'apartment.access_denied');
        $this->withToken($tokens->generate($user, ['Auditor'])['accessToken']);
        $this->getJson('/members'.$query)->assertOk();
        $this->postJson('/members', $this->input())->assertForbidden();
        $this->putJson('/members/'.$id, $input)->assertForbidden();
        $this->deleteJson('/members/'.$id.$query)->assertForbidden();
    }

    public function test_resident_cast_preserves_stored_and_repository_string_values(): void
    {
        $input = $this->input();
        $created = $this->members->createMember($this->actor, $input);
        self::assertSame('Owner', $created['residentType']);
        $member = Member::findOrFail($created['id']);
        self::assertSame(ResidentType::Owner, $member->ResidentType);
        self::assertSame('Owner', $member->getRawOriginal('ResidentType'));
        $updated = $this->members->updateMember($this->actor, array_replace($input, [
            'memberId' => $created['id'], 'residentType' => 'Tenant', 'ownerFullName' => 'Owner', 'isActive' => true,
        ]));
        self::assertSame('Tenant', $updated['residentType']);
        $member->refresh();
        self::assertSame(ResidentType::Tenant, $member->ResidentType);
        self::assertSame('Tenant', $member->getRawOriginal('ResidentType'));
    }

    public function test_member_lists_reject_lazy_balance_loading_and_allow_eager_loading(): void
    {
        $first = $this->members->createMember($this->actor, $this->input());
        $second = $this->members->createMember($this->actor, $this->input());
        $this->balance($first['id'], '125.50');
        $this->balance($second['id'], '-20.25');
        $query = Member::forApartment($this->apartment)->whereIn('Id', [$first['id'], $second['id']]);
        $unloaded = (clone $query)->get();

        try {
            $unloaded->first()->balance;
            self::fail('Unloaded balance access must reject an N+1 query.');
        } catch (LazyLoadingViolationException $exception) {
            self::assertSame('balance', $exception->relation);
        }

        $loaded = $query->with('balance')->get()->keyBy('Id');
        self::assertSame('125.50', $loaded[$first['id']]->balance->Balance);
        self::assertSame('-20.25', $loaded[$second['id']]->balance->Balance);
    }

    public function test_repository_creation_initializes_one_zero_balance(): void
    {
        $created = $this->members->createMember($this->actor, $this->input());
        $balance = DB::table('MemberBalances')->where('MemberId', $created['id']);

        self::assertSame(1, $balance->count());
        self::assertSame([
            'MemberId' => $created['id'], 'ApartmentId' => $this->apartment,
            'AccrualTotal' => '0.00', 'PaymentTotal' => '0.00', 'Balance' => '0.00',
            'EarliestDueDate' => null,
            'UpdatedAt' => DB::table('Members')->where('Id', $created['id'])->value('CreatedAt'),
        ], (array) $balance->first());
    }

    public function test_factory_creation_initializes_balance_once_and_updates_preserve_it(): void
    {
        $member = MemberFactory::new()->create(['ApartmentId' => $this->apartment]);
        $balance = DB::table('MemberBalances')->where('MemberId', $member->Id);
        self::assertSame(1, $balance->count());
        self::assertSame('0.00', $balance->value('Balance'));

        $balance->update([
            'AccrualTotal' => '125.50', 'PaymentTotal' => '25.25', 'Balance' => '100.25',
            'EarliestDueDate' => '2026-11-15', 'UpdatedAt' => '2026-10-01 12:00:00+00',
        ]);
        $before = (array) $balance->first();
        $member->fill(['FirstName' => 'Updated member'])->save();
        $this->members->updateMember($this->actor, $this->input([
            'memberId' => $member->Id, 'phoneNumber' => $member->PhoneNumber, 'isActive' => true,
        ]));
        $member->refresh()->save();

        self::assertSame(1, $balance->count());
        self::assertSame($before, (array) $balance->first());
    }

    public function test_balance_insert_failure_rolls_back_member_creation(): void
    {
        DB::statement('ALTER TABLE "MemberBalances" ADD CONSTRAINT member_observer_balance_failure CHECK ("ApartmentId" <> \''.$this->apartment.'\')');
        try {
            try {
                $this->members->createMember($this->actor, $this->input());
                self::fail('A failed balance insert must fail member creation.');
            } catch (QueryException $exception) {
                self::assertSame('23514', $exception->errorInfo[0]);
                self::assertStringContainsString('member_observer_balance_failure', $exception->getMessage());
            }

            self::assertFalse(DB::table('Members')->where('ApartmentId', $this->apartment)->exists());
            self::assertFalse(DB::table('MemberBalances')->where('ApartmentId', $this->apartment)->exists());
        } finally {
            DB::statement('ALTER TABLE "MemberBalances" DROP CONSTRAINT member_observer_balance_failure');
        }
    }

    public function test_filtered_summaries_are_independent_of_pages_with_lexical_and_stable_sorts(): void
    {
        $a = $this->members->createMember($this->actor, $this->input(['unitNumber' => '10', 'firstName' => 'Ada']));
        $b = $this->members->createMember($this->actor, $this->input(['unitNumber' => '2', 'firstName' => 'Brian']));
        $c = $this->members->createMember($this->actor, $this->input(['unitNumber' => '2', 'firstName' => 'Brian']));
        $this->balance($a['id'], '100.10');
        $this->balance($b['id'], '20.20');
        $this->balance($c['id'], '-7.30');
        $this->members->deactivateMember($this->actor, ['apartmentId' => $this->apartment, 'memberId' => $b['id']]);
        $query = ['apartmentId' => $this->apartment, 'pageSize' => 1];
        $list = $this->members->listMembers($this->actor, $query);
        self::assertSame($a['id'], $list['page']['items'][0]['id']);
        self::assertSame(3, $list['page']['totalCount']);
        self::assertSame(120.3, $list['totalDebt']);
        self::assertSame(7.3, $list['totalCredit']);
        self::assertSame(2, $list['debtorCount']);
        $filtered = $this->members->listMembers($this->actor, $query + ['search' => '  bRiAn ', 'balanceStatus' => 'InDebt']);
        self::assertSame(20.2, $filtered['totalDebt']);
        self::assertSame(1, $filtered['page']['totalCount']);
        $active = $this->members->listMembers($this->actor, $query + ['activeOnly' => true]);
        self::assertSame(100.1, $active['totalDebt']);
        $sorted = $this->members->exportMembers($this->actor, ['apartmentId' => $this->apartment, 'sortBy' => ' fullName ', 'sortDirection' => 'DESC']);
        $ties = [$b['id'], $c['id']];
        sort($ties);
        self::assertSame([...$ties, $a['id']], array_column($sorted['rows'], 'id'));
        $notDescending = $this->members->exportMembers($this->actor, ['apartmentId' => $this->apartment, 'sortDirection' => ' desc ']);
        self::assertSame($a['id'], $notDescending['rows'][0]['id']);
        foreach ([0 => 25, 501 => 500] as $requested => $expected) {
            self::assertSame($expected, $this->members->listMembers($this->actor, ['apartmentId' => $this->apartment, 'pageSize' => $requested])['page']['pageSize']);
        }
        DB::table('MemberBalances')->where('MemberId', $a['id'])->delete();
        $zero = $this->members->listMembers($this->actor, $query + ['balanceStatus' => 'Balanced']);
        self::assertSame($a['id'], $zero['page']['items'][0]['id']);
        self::assertSame(0.0, $zero['page']['items'][0]['balance']);
    }

    public function test_detail_returns_existing_categories_and_only_ten_latest_movements(): void
    {
        $member = $this->members->createMember($this->actor, $this->input());
        $this->balance($member['id'], '10.00');
        DB::table('MemberBalances')->where('MemberId', $member['id'])->update(['EarliestDueDate' => now('UTC')->toDateString()]);
        foreach (['Fuel', 'Dues'] as $type) {
            DB::table('MemberBalanceItems')->insert(['MemberId' => $member['id'], 'ApartmentId' => $this->apartment, 'ExpenseType' => $type,
                'AccrualTotal' => '5.00', 'PaymentTotal' => '0.00', 'Balance' => '5.00', 'UpdatedAt' => now()]);
        }
        for ($i = 0; $i < 12; $i++) {
            DB::table('Transactions')->insert(['Id' => (string) Str::uuid(), 'ApartmentId' => $this->apartment, 'MemberId' => $member['id'],
                'ExpenseType' => 'Dues', 'Direction' => 'Accrual', 'Amount' => '1.00', 'TransactionDate' => '2026-10-01',
                'RecordedAt' => '2026-10-01 12:00:'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).'+00', 'Description' => (string) $i]);
        }
        $detail = $this->members->getMember($this->actor, ['apartmentId' => $this->apartment, 'memberId' => $member['id']]);
        self::assertSame(['Dues', 'Fuel'], array_column($detail['items'], 'expenseType'));
        self::assertSame('Owner', $detail['residentType']);
        self::assertSame('Dues', $detail['recentTransactions'][0]['expenseType']);
        self::assertSame('Accrual', $detail['recentTransactions'][0]['direction']);
        self::assertSame('2026-10-01', $detail['recentTransactions'][0]['transactionDate']);
        self::assertCount(10, $detail['recentTransactions']);
        self::assertSame('11', $detail['recentTransactions'][0]['description']);
        self::assertSame('2', $detail['recentTransactions'][9]['description']);
        self::assertArrayNotHasKey('periodYear', $detail['recentTransactions'][0]);
        self::assertTrue($detail['isOverdue']);
    }

    public function test_export_cap_is_applied_before_binary_generation_and_ignores_pagination(): void
    {
        for ($batch = 0; $batch < 11; $batch++) {
            $rows = [];
            for ($i = $batch * 500; $i < min(5001, ($batch + 1) * 500); $i++) {
                $rows[] = ['Id' => (string) Str::uuid(), 'ApartmentId' => $this->apartment, 'FirstName' => 'Member', 'LastName' => (string) $i,
                    'UnitNumber' => str_pad((string) $i, 5, '0', STR_PAD_LEFT), 'PhoneNumber' => '533'.str_pad((string) $i, 7, '0', STR_PAD_LEFT),
                    'ResidentType' => 'Owner', 'IsActive' => true, 'CreatedAt' => now()];
            }
            DB::table('Members')->insert($rows);
        }
        $data = $this->members->exportMembers($this->actor, ['apartmentId' => $this->apartment, 'page' => 100, 'pageSize' => 1]);
        self::assertCount(5000, $data['rows']);
        self::assertSame('04999', $data['rows'][4999]['unitNumber']);
        $path = tempnam(sys_get_temp_dir(), 'member-cap-');
        try {
            file_put_contents($path, $this->app->make(MemberExportService::class)->generate($data)['bytes']);
            $book = IOFactory::load($path);
            self::assertSame(5001, $book->getActiveSheet()->getHighestRow());
            self::assertSame('G', $book->getActiveSheet()->getHighestColumn());
            $book->disconnectWorksheets();
        } finally {
            unlink($path);
        }
    }

    public function test_every_repository_operation_rejects_ungranted_apartment(): void
    {
        foreach (['createMember', 'listMembers', 'exportMembers', 'getMember', 'updateMember', 'deactivateMember'] as $operation) {
            try {
                $this->members->$operation((string) Str::uuid(), ['apartmentId' => $this->apartment]);
                self::fail('Ungranting must prevent all member access.');
            } catch (HttpResponseException $error) {
                self::assertSame(403, $error->getResponse()->getStatusCode());
            }
        }
    }
}
