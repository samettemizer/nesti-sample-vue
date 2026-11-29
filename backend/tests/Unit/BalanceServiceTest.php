<?php

namespace Tests\Unit;

use App\Domains\Apartments\Enums\HeatingType;
use App\Domains\Members\Enums\ResidentType;
use App\Domains\Transactions\Enums\ExpenseType;
use App\Domains\Transactions\Services\BalanceService;
use App\Support\Api;
use PHPUnit\Framework\TestCase;

class BalanceServiceTest extends TestCase
{
    public function test_rounding_is_away_from_zero_after_exact_subtraction(): void
    {
        $this->assertSame('1.01', Api::money('1.005'));
        $this->assertSame('-1.01', Api::money('-1.005'));
        $this->assertSame('0.33', BalanceService::balance('1.005', '0.674'));
        $this->assertSame('-0.33', BalanceService::balance('0.674', '1.005'));
        $this->assertSame('9999999999999999.99', BalanceService::balance('9999999999999999.99', '0'));
    }

    public function test_bulk_exemptions_preserve_zero_fuel_records(): void
    {
        $this->assertNull(BalanceService::assessment(ExpenseType::BuildingRepairs, HeatingType::CentralHeating, ResidentType::Tenant, '200', true));
        $this->assertNull(BalanceService::assessment(ExpenseType::Dues, HeatingType::CentralHeating, ResidentType::Tenant, '1000', false));
        $this->assertSame('0.00', BalanceService::assessment(ExpenseType::Fuel, HeatingType::IndividualBoiler, ResidentType::Tenant, '500', true));
        $this->assertSame('0.00', BalanceService::assessment(ExpenseType::OtherExpenses, HeatingType::CentralHeating, ResidentType::Owner, '0', false));
        $this->assertSame('1.01', BalanceService::assessment(ExpenseType::Dues, HeatingType::CentralHeating, ResidentType::Owner, '1.005', false));
    }
}
