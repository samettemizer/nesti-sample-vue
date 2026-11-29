<?php

namespace App\Domains\Transactions\Services;

use App\Domains\Apartments\Enums\HeatingType;
use App\Domains\Members\Enums\ResidentType;
use App\Domains\Transactions\Enums\ExpenseType;
use App\Domains\Transactions\Enums\TransactionDirection;
use App\Support\Api;
use Illuminate\Support\Facades\DB;

class BalanceService
{
    public static function balance(string $assessments, string $payments): string
    {
        $scale = max(strlen(explode('.', $assessments, 2)[1] ?? ''), strlen(explode('.', $payments, 2)[1] ?? ''), 2);

        return Api::money(bcsub($assessments, $payments, $scale));
    }

    public static function assessment(ExpenseType $category, HeatingType $heating, ResidentType $resident, string $amount, bool $chargeTenant): ?string
    {
        if ($resident === ResidentType::Tenant && ($category === ExpenseType::BuildingRepairs || ! $chargeTenant)) {
            return null;
        }

        return $category === ExpenseType::Fuel && $heating === HeatingType::IndividualBoiler ? '0.00' : Api::money($amount);
    }

    // The caller holds the Member row lock and has already persisted the ledger change.
    public function recalculate(string $memberId, string $apartmentId): string
    {
        $ledger = DB::table('Transactions')->where('MemberId', $memberId);
        $totals = (clone $ledger)->select('ExpenseType')
            ->selectRaw('COALESCE(SUM(CASE WHEN "Direction" = ? THEN "Amount" ELSE 0 END), 0) AS assessments', [TransactionDirection::Accrual->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN "Direction" = ? THEN "Amount" ELSE 0 END), 0) AS payments', [TransactionDirection::Payment->value])
            ->groupBy('ExpenseType')->get()->keyBy('ExpenseType');
        $categories = DB::table('MemberBalanceItems')->where('MemberId', $memberId)->pluck('ExpenseType')
            ->merge($totals->keys())->unique();
        $assessments = '0.00';
        $payments = '0.00';
        $now = now('UTC');

        foreach ($categories as $category) {
            $row = $totals->get($category);
            $debt = (string) ($row->assessments ?? '0.00');
            $paid = (string) ($row->payments ?? '0.00');
            $assessments = bcadd($assessments, $debt, 2);
            $payments = bcadd($payments, $paid, 2);
            DB::table('MemberBalanceItems')->updateOrInsert(
                ['MemberId' => $memberId, 'ExpenseType' => $category],
                ['ApartmentId' => $apartmentId, 'AccrualTotal' => $debt, 'PaymentTotal' => $paid,
                    'Balance' => self::balance($debt, $paid), 'UpdatedAt' => $now],
            );
        }

        $balance = self::balance($assessments, $payments);
        $deadline = bccomp($balance, '0', 2) > 0 ? (clone $ledger)->whereNotNull('DueDate')->min('DueDate') : null;
        DB::table('MemberBalances')->updateOrInsert(
            ['MemberId' => $memberId],
            ['ApartmentId' => $apartmentId, 'AccrualTotal' => $assessments, 'PaymentTotal' => $payments,
                'Balance' => $balance, 'EarliestDueDate' => $deadline, 'UpdatedAt' => $now],
        );

        return $balance;
    }
}
