<?php

namespace Tests\Unit;

use App\Support\Api;
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase
{
    public function test_money_rounds_away_from_zero_without_rounding_operands(): void
    {
        self::assertSame('1.01', Api::money('1.005'));
        self::assertSame('-1.01', Api::money('-1.005'));
        self::assertSame('0.33', Api::money(bcsub('1.005', '0.674', 3)));
        self::assertSame('100.50', Api::money('1.005e2'));
        self::assertSame('0.00001', Api::decimal('1e-5'));
    }

    public function test_balance_state_preserves_decimal_sign_and_zero(): void
    {
        self::assertSame('InDebt', Api::state('0.01'));
        self::assertSame('InCredit', Api::state('-0.01'));
        self::assertSame('Balanced', Api::state('0.00'));
    }

    public function test_phone_normalization_and_null_omission_preserve_values(): void
    {
        self::assertSame('5551234567', Api::phone('+90 (0555) 123 45 67'));
        self::assertNull(Api::phone('123'));
        self::assertSame(['zero' => 0, 'false' => false, 'empty' => '', 'list' => []], Api::clean(['zero' => 0, 'false' => false, 'empty' => '', 'null' => null, 'list' => []]));
    }
}
