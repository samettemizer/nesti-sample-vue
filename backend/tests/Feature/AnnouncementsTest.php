<?php

namespace Tests\Feature;

use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\Services\TokenService;
use App\Domains\Announcements\Http\Requests\CreateAnnouncementRequest;
use App\Domains\Announcements\Models\Announcement;
use App\Domains\Announcements\Repository\AnnouncementsEloquent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AnnouncementsTest extends TestCase
{
    use RefreshDatabase;

    private string $actor;
    private string $apartment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 10, 23)->startOfDay());
        $this->actor = (string) Str::uuid();
        DB::table('Users')->insert([
            'Id' => $this->actor, 'FullName' => 'Test Manager', 'IsActive' => true,
            'CreatedAt' => now(), 'EmailConfirmed' => false, 'PhoneNumberConfirmed' => false,
            'TwoFactorEnabled' => false, 'LockoutEnabled' => false, 'AccessFailedCount' => 0,
        ]);
        $this->apartment = $this->apartment('Apartments A');
        DB::table('ApartmentUsers')->insert(['ApartmentId' => $this->apartment, 'UserId' => $this->actor, 'AddedAt' => now()]);
    }

    public function test_announcement_window_is_inclusive_and_deletion_is_permanent(): void
    {
        $repository = new AnnouncementsEloquent;
        $input = ['apartmentId' => $this->apartment, 'title' => ' Title ', 'content' => ' Content '];
        $today = $repository->createAnnouncement($this->actor, [...$input, 'expiresOn' => '2026-10-23']);
        $this->assertSame('Title', $today['title']);
        $this->assertSame('2026-10-23', $today['publishedOn']);
        $this->assertArrayNotHasKey('expiresOn', $repository->createAnnouncement($this->actor, [...$input, 'publishedOn' => '2026-10-24']));
        $repository->createAnnouncement($this->actor, [...$input, 'expiresOn' => '2026-10-22']);
        $inactive = $repository->createAnnouncement($this->actor, $input);
        $updated = $repository->updateAnnouncement($this->actor, [...$input,
            'announcementId' => $inactive['id'], 'publishedOn' => '2026-10-23', 'isActive' => false]);
        $this->assertArrayNotHasKey('createdAt', $updated);
        $active = $repository->listAnnouncements($this->actor, ['apartmentId' => $this->apartment, 'activeOnly' => true]);
        $this->assertSame([$today['id']], array_column($active['items'], 'id'));
        $all = $repository->listAnnouncements($this->actor, ['apartmentId' => $this->apartment, 'pageSize' => 0]);
        $this->assertSame(4, $all['totalCount']);
        $this->assertSame(25, $all['pageSize']);
        $this->assertSame(500, $repository->listAnnouncements($this->actor, ['apartmentId' => $this->apartment, 'pageSize' => 501])['pageSize']);
        $repository->deleteAnnouncement($this->actor, ['apartmentId' => $this->apartment, 'announcementId' => $today['id']]);
        $this->assertFalse(Announcement::whereKey($today['id'])->exists());
    }

    public function test_blank_search_preserves_existing_results(): void
    {
        $this->seedAnnouncements();
        $repository = new AnnouncementsEloquent;
        $baseline = $repository->listAnnouncements($this->actor, ['apartmentId' => $this->apartment]);
        $this->assertSame(6, $baseline['totalCount']);
        foreach ([null, '', '   '] as $search) {
            $this->assertSame($baseline, $repository->listAnnouncements($this->actor,
                ['apartmentId' => $this->apartment, 'search' => $search]));
        }
        $this->assertCount(6, $this->titles(['search' => '']));
        $this->assertCount(6, $this->titles(['search' => '   ']));
        $this->assertCount(6, $this->titles([]));
    }

    public function test_search_matches_title_or_content_case_insensitively_within_the_apartment(): void
    {
        $this->seedAnnouncements();
        $this->assertSame(['Water outage'], $this->titles(['search' => 'outage']));
        $this->assertSame(['Elevator maintenance'], $this->titles(['search' => 'inspection']));
        $this->assertSame(['Meeting'], $this->titles(['search' => '  GENERAL MEETING ']));
        // "Other water" belongs to another apartment the actor can access and must not leak.
        $this->assertSame(['Upcoming water', 'Inactive water', 'Elevator maintenance', 'Past water', 'Water outage'],
            $this->titles(['search' => 'water']));
        $this->assertSame([], $this->titles(['search' => 'no-such-thing']));
    }

    public function test_search_keeps_ilike_wildcards(): void
    {
        $this->seedAnnouncements();
        $this->assertCount(6, $this->titles(['search' => '%']));
        $this->assertSame(['Water outage'], $this->titles(['search' => 'Water_out']));
        $this->assertSame(['Elevator maintenance'], $this->titles(['search' => 'Elev%maintenance']));
    }

    public function test_search_does_not_bypass_apartment_access(): void
    {
        $this->seedAnnouncements();
        $this->authorize();
        $this->getJson('/announcements?'.http_build_query(['apartmentId' => $this->apartment('Unauthorized'), 'search' => 'water']))
            ->assertForbidden()->assertJsonPath('code', 'apartment.access_denied');
    }

    public function test_publication_date_bounds_are_inclusive_and_independent(): void
    {
        $this->seedAnnouncements();
        $this->assertSame(['Upcoming water', 'Inactive water', 'Meeting', 'Elevator maintenance'], $this->titles(['publishedFrom' => '2026-10-10']));
        $this->assertSame(['Upcoming water', 'Inactive water'], $this->titles(['publishedFrom' => '2026-10-11']));
        $this->assertSame(['Past water', 'Water outage'], $this->titles(['publishedTo' => '2026-10-05']));
        $this->assertSame(['Water outage'], $this->titles(['publishedTo' => '2026-10-04']));
        $this->assertSame(['Meeting', 'Elevator maintenance'], $this->titles(['publishedFrom' => '2026-10-10', 'publishedTo' => '2026-10-10']));
        $this->assertSame(['Inactive water', 'Meeting', 'Elevator maintenance'], $this->titles(['publishedFrom' => '2026-10-10', 'publishedTo' => '2026-10-12']));
        $this->assertSame([], $this->titles(['publishedFrom' => '2026-10-13', 'publishedTo' => '2026-10-13']));
    }

    public function test_search_dates_and_active_only_combine_with_and(): void
    {
        $this->seedAnnouncements();
        $query = ['search' => 'water', 'publishedFrom' => '2026-10-02', 'publishedTo' => '2026-10-31'];
        $this->assertSame(['Upcoming water', 'Inactive water', 'Elevator maintenance', 'Past water'], $this->titles($query));
        $response = $this->listing([...$query, 'activeOnly' => 'true'])->assertOk();
        $this->assertSame(['Elevator maintenance'], array_column($this->body($response)['items'], 'title'));
        $this->assertSame(1, $this->body($response)['totalCount']);
    }

    public function test_filters_apply_before_counting_and_pagination(): void
    {
        $this->seedAnnouncements();
        $first = $this->body($this->listing(['search' => 'water', 'pageSize' => 2])->assertOk());
        $this->assertSame(['Upcoming water', 'Inactive water'], array_column($first['items'], 'title'));
        $this->assertSame(5, $first['totalCount']);
        $this->assertSame(3, $first['totalPages']);
        $second = $this->body($this->listing(['search' => 'water', 'pageSize' => 2, 'page' => 2])->assertOk());
        $this->assertSame(['Elevator maintenance', 'Past water'], array_column($second['items'], 'title'));
        $last = $this->body($this->listing(['search' => 'water', 'pageSize' => 2, 'page' => 3])->assertOk());
        $this->assertSame(['Water outage'], array_column($last['items'], 'title'));
        $beyond = $this->body($this->listing(['search' => 'water', 'pageSize' => 2, 'page' => 4])->assertOk());
        $this->assertSame([], $beyond['items']);
        $this->assertSame(5, $beyond['totalCount']);
        $none = $this->body($this->listing(['search' => 'no-such-thing'])->assertOk());
        $this->assertSame([], $none['items']);
        $this->assertSame(0, $none['totalCount']);
    }

    public function test_invalid_filters_are_rejected_with_the_error_envelope(): void
    {
        $this->seedAnnouncements();
        foreach ([
            ['publishedFrom' => '2026-13-01'],
            ['publishedFrom' => '23.10.2026'],
            ['publishedTo' => '2026-02-30'],
            ['publishedFrom' => '2026-10-12', 'publishedTo' => '2026-10-11'],
            ['search' => ['water']],
        ] as $query) {
            $this->listing($query)->assertStatus(400)->assertJsonStructure(['errors']);
        }
    }

    public function test_default_order_is_unchanged_and_empty_sort_params_use_it(): void
    {
        [$a, $b, $c, $d] = $this->seedSortable();
        $this->assertSame([$d, $b, $a, $c], $this->ids([]));
        $this->assertSame([$d, $b, $a, $c], $this->ids(['sortBy' => 'publishedOn', 'sortDirection' => 'desc']));
        $this->assertSame([$d, $b, $a, $c], $this->ids(['sortBy' => '', 'sortDirection' => '']));
    }

    public function test_sorts_by_each_column_with_created_at_desc_tie_break(): void
    {
        [$a, $b, $c, $d] = $this->seedSortable();
        // B and A share publishedOn; D and B share the title "Alpha": ties stay CreatedAt desc in both directions.
        $this->assertSame([$c, $b, $a, $d], $this->ids(['sortBy' => 'publishedOn', 'sortDirection' => 'asc']));
        $this->assertSame([$d, $b, $a, $c], $this->ids(['sortBy' => 'title', 'sortDirection' => 'asc']));
        $this->assertSame([$c, $a, $d, $b], $this->ids(['sortBy' => 'title', 'sortDirection' => 'desc']));
        $this->assertSame([$a, $b, $c, $d], $this->ids(['sortBy' => 'createdAt', 'sortDirection' => 'asc']));
        $this->assertSame([$d, $c, $b, $a], $this->ids(['sortBy' => 'createdAt']));
    }

    public function test_paging_across_ties_returns_each_item_once(): void
    {
        $seeded = $this->seedSortable();
        foreach ([[], ['sortBy' => 'title', 'sortDirection' => 'asc'], ['sortBy' => 'publishedOn', 'sortDirection' => 'asc']] as $query) {
            $paged = [];
            foreach ([1, 2, 3, 4] as $page) {
                $paged = [...$paged, ...$this->ids([...$query, 'pageSize' => 1, 'page' => $page])];
            }
            $this->assertSame($this->ids($query), $paged);
            $this->assertEqualsCanonicalizing($seeded, $paged);
        }
    }

    public function test_invalid_sort_values_are_rejected_with_the_error_envelope(): void
    {
        $this->seedSortable();
        $this->listing(['sortBy' => 'priority'])->assertStatus(400)->assertJsonStructure(['errors' => ['SortBy']]);
        $this->listing(['sortDirection' => 'up'])->assertStatus(400)->assertJsonStructure(['errors' => ['SortDirection']]);
        $this->listing(['sortDirection' => 'DESC'])->assertStatus(400)->assertJsonStructure(['errors' => ['SortDirection']]);
    }

    public function test_create_expiry_checks_only_explicit_publication_date(): void
    {
        $request = CreateAnnouncementRequest::create('/', 'POST', ['apartmentId' => $this->apartment,
            'title' => 'Title', 'content' => 'Content', 'expiresOn' => '2026-10-22']);
        $this->assertTrue(Validator::make($request->all(), $request->rules())->passes());
        $request->merge(['publishedOn' => '2026-10-23']);
        $this->assertTrue(Validator::make($request->all(), $request->rules())->fails());
    }

    public function test_apartment_scope_is_enforced_before_announcement_lookup(): void
    {
        $other = $this->apartment('Other');
        $this->assertProblem(403, 'apartment.access_denied', fn () => (new AnnouncementsEloquent)->deleteAnnouncement($this->actor,
            ['apartmentId' => $other, 'announcementId' => (string) Str::uuid()]));
        $this->assertProblem(404, 'announcement.not_found', fn () => (new AnnouncementsEloquent)->deleteAnnouncement($this->actor,
            ['apartmentId' => $this->apartment, 'announcementId' => (string) Str::uuid()]));
    }

    private function authorize(): void
    {
        $tokens = $this->app->make(TokenService::class);
        $this->withToken($tokens->generate(User::findOrFail($this->actor), ['Admin'])['accessToken']);
    }

    // Not named get(): that would clash with the public TestCase::get().
    private function listing(array $query): TestResponse
    {
        $this->authorize();

        return $this->getJson('/announcements?'.http_build_query(['apartmentId' => $this->apartment] + $query));
    }

    private function body(TestResponse $response): array
    {
        $json = $response->json();

        return $json['data'] ?? $json;
    }

    private function ids(array $query): array
    {
        return array_column($this->body($this->listing($query)->assertOk())['items'], 'id');
    }

    /** Four announcements created one minute apart through the repository; returns their ids in creation order. */
    private function seedSortable(): array
    {
        $repository = new AnnouncementsEloquent;
        $ids = [];
        foreach ([['Bravo', '2026-10-10'], ['Alpha', '2026-10-10'], ['Charlie', '2026-10-05'], ['Alpha', '2026-10-12']] as [$title, $date]) {
            $this->travel(1)->minutes();
            $ids[] = $repository->createAnnouncement($this->actor,
                ['apartmentId' => $this->apartment, 'title' => $title, 'content' => 'Content', 'publishedOn' => $date])['id'];
        }

        return $ids;
    }

    private function titles(array $query): array
    {
        return array_column($this->body($this->listing($query)->assertOk())['items'], 'title');
    }

    /** Six announcements in the actor's apartment plus one in another apartment the actor can also access. */
    private function seedAnnouncements(): void
    {
        $this->announcement($this->apartment, 'Water outage', 'Taps closed tomorrow', '2026-10-01');
        $this->announcement($this->apartment, 'Elevator maintenance', 'Water plumbing inspection', '2026-10-10');
        $this->announcement($this->apartment, 'Meeting', 'General meeting agenda', '2026-10-10',
            ['CreatedAt' => now()->addMinute()]);
        $this->announcement($this->apartment, 'Upcoming water', 'Plan', '2026-10-30');
        $this->announcement($this->apartment, 'Past water', 'Finished', '2026-10-05', ['ExpiresOn' => '2026-10-20']);
        $this->announcement($this->apartment, 'Inactive water', 'Closed', '2026-10-12', ['IsActive' => false]);
        $other = $this->apartment('Other Apartments');
        DB::table('ApartmentUsers')->insert(['ApartmentId' => $other, 'UserId' => $this->actor, 'AddedAt' => now()]);
        $this->announcement($other, 'Other water', 'Water in another apartment', '2026-10-10');
    }

    private function announcement(string $apartment, string $title, string $content, string $publishedOn, array $extra = []): void
    {
        DB::table('Announcements')->insert(array_replace([
            'Id' => (string) Str::uuid(), 'ApartmentId' => $apartment, 'Title' => $title, 'Content' => $content,
            'PublishedOn' => $publishedOn, 'ExpiresOn' => null, 'IsActive' => true,
            'CreatedByUserId' => $this->actor, 'CreatedAt' => now(),
        ], $extra));
    }

    private function apartment(string $name): string
    {
        $id = (string) Str::uuid();
        DB::table('Apartments')->insert(['Id' => $id, 'Name' => $name, 'HeatingType' => 'CentralHeating',
            'PaymentDueDay' => 15, 'IsActive' => false, 'CreatedAt' => now(), 'CreatedByUserId' => $this->actor]);
        return $id;
    }

    private function assertProblem(int $status, string $code, callable $operation): void
    {
        try {
            $operation();
            $this->fail('Expected a problem response.');
        } catch (HttpResponseException $exception) {
            $this->assertSame($status, $exception->getResponse()->getStatusCode());
            $this->assertSame($code, json_decode($exception->getResponse()->getContent(), true)['code']);
        }
    }
}
