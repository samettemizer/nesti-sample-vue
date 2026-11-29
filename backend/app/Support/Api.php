<?php

namespace App\Support;

use App\Domains\Transactions\Enums\BalanceStatus;
use App\Enums\ErrorType;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

final class Api
{
    public static function fail(ErrorType $type, string $code, string $title, string $detail): never
    {
        $status = $type->status();
        throw new HttpResponseException(response()->json([
            'type' => 'https://fuat.local/errors/'.$code, 'title' => $title,
            'status' => $status, 'detail' => $detail, 'code' => $code,
            'instance' => request()->getPathInfo(), 'traceId' => (string) \Illuminate\Support\Str::uuid(),
        ], $status));
    }

    public static function access(string $actorId, string $apartmentId): void
    {
        if (!DB::table('ApartmentUsers')->where('UserId', $actorId)->where('ApartmentId', $apartmentId)->exists()) {
            self::fail(ErrorType::Forbidden, 'apartment.access_denied', 'Access denied', 'You do not have access to this apartment.');
        }
    }

    public static function clean(array $data): array
    {
        foreach ($data as $key => $value) {
            if ($value === null) { unset($data[$key]); }
            elseif (is_array($value)) { $data[$key] = self::clean($value); }
        }
        return $data;
    }

    public static function page(array $items, int $total, array $input): array
    {
        $page = max(1, (int) ($input['page'] ?? 1));
        $size = (int) ($input['pageSize'] ?? 25);
        $size = $size < 1 ? 25 : min(500, $size);
        return ['items' => $items, 'totalCount' => $total, 'page' => $page, 'pageSize' => $size, 'totalPages' => (int) ceil($total / $size)];
    }

    public static function phone(?string $value): ?string
    {
        $digits = preg_replace('/[^0-9]/', '', $value ?? '');
        if (strlen($digits) > 10 && str_starts_with($digits, '90')) { $digits = substr($digits, 2); }
        $digits = ltrim($digits, '0');
        return preg_match('/^[1-9][0-9]{9}$/D', $digits) ? $digits : null;
    }

    public static function decimal(string|int|float $value): string
    {
        $text = (string) $value;
        if (!preg_match('/^([+-]?)(\d*)(?:\.(\d*))?(?:[eE]([+-]?\d+))?$/D', $text, $m) || ($m[2] === '' && ($m[3] ?? '') === '')) {
            throw new \InvalidArgumentException('Invalid decimal number.');
        }
        $exponent = (int) ($m[4] ?? 0);
        if (abs($exponent) > 1000) { throw new \InvalidArgumentException('Decimal number is out of range.'); }
        $digits = $m[2].($m[3] ?? '');
        $point = strlen($m[2]) + $exponent;
        if ($point <= 0) { $number = '0.'.str_repeat('0', -$point).$digits; }
        elseif ($point >= strlen($digits)) { $number = $digits.str_repeat('0', $point - strlen($digits)); }
        else { $number = substr($digits, 0, $point).'.'.substr($digits, $point); }
        return ($m[1] === '-' ? '-' : '').$number;
    }

    public static function money(string|int|float $value): string
    {
        $value = self::decimal($value);
        return bcadd($value, str_starts_with($value, '-') ? '-0.005' : '0.005', 2);
    }

    public static function state(string $balance): string
    {
        return (match (bccomp($balance, '0', 2)) {
            1 => BalanceStatus::InDebt,
            -1 => BalanceStatus::InCredit,
            default => BalanceStatus::Balanced,
        })->value;
    }
}
