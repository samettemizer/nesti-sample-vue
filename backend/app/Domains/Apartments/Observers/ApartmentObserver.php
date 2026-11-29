<?php

namespace App\Domains\Apartments\Observers;

use App\Domains\Apartments\Enums\HeatingType;
use App\Domains\Apartments\Models\Apartment;
use App\Domains\Transactions\Enums\ExpenseType;
use App\Support\Api;
use LogicException;

final class ApartmentObserver
{
    public function creating(Apartment $apartment): void
    {
        if ($apartment->initialExpenseAmounts !== null && $apartment->getConnection()->transactionLevel() === 0) {
            throw new LogicException('Apartment onboarding requires an active transaction.');
        }
    }

    public function created(Apartment $apartment): void
    {
        $amounts = $apartment->initialExpenseAmounts;
        if ($amounts === null) {
            return;
        }
        $apartment->initialExpenseAmounts = null;

        $apartment->getConnection()->table('ApartmentUsers')->insert([
            'ApartmentId' => $apartment->Id, 'UserId' => $apartment->CreatedByUserId, 'AddedAt' => $apartment->CreatedAt,
        ]);
        foreach (ExpenseType::cases() as $type) {
            $amount = $amounts[lcfirst($type->value)] ?? 0;
            $apartment->expenseSettings()->create([
                'ExpenseType' => $type,
                'DefaultAmount' => $type === ExpenseType::Fuel && $apartment->HeatingType === HeatingType::IndividualBoiler ? '0.00' : Api::money($amount),
                'ChargeTenant' => true, 'IsActive' => true, 'UpdatedAt' => $apartment->CreatedAt,
            ]);
        }
    }
}
