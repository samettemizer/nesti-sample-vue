<?php

namespace Tests\Feature;

use App\Domains\Apartments\Http\Resources\ApartmentResource;
use App\Domains\Authentication\Http\Resources\CurrentUserResource;
use App\Domains\Authentication\Http\Resources\LoginResource;
use App\Domains\Authentication\Http\Resources\TokenResource;
use App\Domains\Announcements\Http\Resources\AnnouncementResource;
use App\Domains\Members\Http\Resources\MemberResource;
use App\Domains\PanelUsers\Http\Resources\PanelUserResource;
use Tests\TestCase;

class DomainResourcesTest extends TestCase
{
    public function test_authentication_views_do_not_leak_credentials_or_other_views_fields(): void
    {
        $tokens = ['accessToken' => '1|opaque-access', 'accessTokenExpiresAt' => '2026-10-24T12:15:00Z',
            'refreshToken' => 'opaque-refresh', 'refreshTokenExpiresAt' => '2026-11-07T12:00:00Z'];
        $identity = ['userId' => 'user-id', 'fullName' => 'Alex Reed', 'email' => 'test@example.test',
            'roles' => ['Admin'], 'apartments' => [['id' => 'apartment-id', 'name' => 'Apartment',
                'isActive' => false, 'createdByUserId' => 'private-id']]];
        $payload = $tokens + $identity + ['PasswordHash' => 'private-hash', 'SecurityStamp' => 'private-stamp',
            'TokenHash' => 'private-token-hash'];

        $login = (new LoginResource($payload))->response()->getData(true);
        self::assertSame([['id' => 'apartment-id', 'name' => 'Apartment']], $login['apartments']);
        self::assertArrayNotHasKey('data', $login);
        self::assertArrayNotHasKey('PasswordHash', $login);
        self::assertArrayNotHasKey('SecurityStamp', $login);
        self::assertArrayNotHasKey('TokenHash', $login);
        self::assertSame($tokens, (new TokenResource($payload))->response()->getData(true));

        $me = (new CurrentUserResource($payload))->response()->getData(true);
        self::assertSame([['id' => 'apartment-id', 'name' => 'Apartment', 'isActive' => false]], $me['apartments']);
        self::assertArrayNotHasKey('accessToken', $me);
        self::assertArrayNotHasKey('refreshToken', $me);
        self::assertArrayNotHasKey('PasswordHash', $me);
    }

    public function test_panel_user_keeps_false_zero_and_empty_grants_but_drops_private_fields(): void
    {
        $data = (new PanelUserResource([
            'userId' => 'user-id', 'fullName' => 'Manager', 'email' => 'manager@example.test',
            'roles' => [], 'isActive' => false, 'apartmentIds' => [], 'revokedTokenCount' => 0,
            'createdAt' => null, 'PasswordHash' => 'private-hash', 'SecurityStamp' => 'private-stamp',
            'apartments' => [['apartmentId' => 'apartment-id', 'name' => 'Apartment', 'address' => 'private-address']],
        ]))->response()->getData(true);

        self::assertFalse($data['isActive']);
        self::assertSame(0, $data['revokedTokenCount']);
        self::assertSame([], $data['roles']);
        self::assertSame([], $data['apartmentIds']);
        self::assertSame([['apartmentId' => 'apartment-id', 'name' => 'Apartment']], $data['apartments']);
        self::assertArrayNotHasKey('createdAt', $data);
        self::assertArrayNotHasKey('PasswordHash', $data);
        self::assertArrayNotHasKey('SecurityStamp', $data);
    }

    public function test_apartment_settings_omit_nulls_without_losing_false_zero_or_empty_text(): void
    {
        $data = (new ApartmentResource([
            'id' => 'apartment-id', 'name' => 'Apartment', 'heatingType' => 'CentralHeating', 'paymentDueDay' => 15,
            'address' => '', 'whatsAppNumber' => null, 'isActive' => false, 'memberCount' => 0,
            'totalDebt' => 0.0, 'fuelAmountReset' => false, 'createdByUserId' => 'private-id',
            'expenseSettings' => [['expenseType' => 'Dues', 'defaultAmount' => 0.0,
                'chargeTenant' => false, 'isActive' => false, 'updatedAt' => null, 'apartmentId' => 'private-id']],
        ]))->response()->getData(true);

        self::assertSame('', $data['address']);
        self::assertFalse($data['isActive']);
        self::assertSame(0, $data['memberCount']);
        self::assertSame(0, $data['totalDebt']);
        self::assertFalse($data['fuelAmountReset']);
        self::assertArrayNotHasKey('whatsAppNumber', $data);
        self::assertArrayNotHasKey('createdByUserId', $data);
        self::assertSame([['expenseType' => 'Dues', 'defaultAmount' => 0,
            'chargeTenant' => false, 'isActive' => false]], $data['expenseSettings']);
    }

    public function test_member_detail_filters_nested_financial_rows_and_keeps_empty_history(): void
    {
        $payload = ['id' => 'member-id', 'firstName' => 'Alex', 'lastName' => 'Reed', 'unitNumber' => '1',
            'phoneNumber' => '5321234567', 'residentType' => 'Tenant', 'isActive' => false,
            'notes' => '', 'email' => null, 'balance' => -0.25, 'isOverdue' => false, 'earliestDueDate' => null,
            'items' => [['expenseType' => 'Dues', 'accrualTotal' => 0.0, 'paymentTotal' => 0.25,
                'balance' => -0.25, 'UpdatedAt' => 'private-timestamp']], 'recentTransactions' => []];
        $data = (new MemberResource($payload))->response()->getData(true);

        self::assertFalse($data['isActive']);
        self::assertFalse($data['isOverdue']);
        self::assertSame('', $data['notes']);
        self::assertSame(-0.25, $data['balance']);
        self::assertSame([], $data['recentTransactions']);
        self::assertArrayNotHasKey('email', $data);
        self::assertArrayNotHasKey('earliestDueDate', $data);
        self::assertSame([['expenseType' => 'Dues', 'accrualTotal' => 0, 'paymentTotal' => 0.25,
            'balance' => -0.25]], $data['items']);
        unset($payload['items'], $payload['recentTransactions']);
        $summary = (new MemberResource($payload))->response()->getData(true);
        self::assertArrayNotHasKey('items', $summary);
        self::assertArrayNotHasKey('recentTransactions', $summary);
    }

    public function test_announcement_omits_nulls_and_private_fields_but_keeps_inactive_status(): void
    {
        $announcement = ['id' => 'announcement-id', 'apartmentId' => 'apartment-id', 'title' => 'Announcement',
            'content' => 'Content', 'publishedOn' => '2026-10-24', 'expiresOn' => null, 'isActive' => false,
            'createdAt' => '2026-10-24T12:00:00Z', 'CreatedByUserId' => 'private-id'];
        $panel = (new AnnouncementResource($announcement))->response()->getData(true);
        self::assertFalse($panel['isActive']);
        self::assertArrayNotHasKey('expiresOn', $panel);
        self::assertArrayNotHasKey('CreatedByUserId', $panel);
    }
}
