<?php

namespace App\Domains\Apartments\Observers;

use App\Domains\Apartments\Models\ApartmentExpenseSetting;
use App\Domains\Transactions\Enums\ExpenseType;

final class ApartmentExpenseSettingObserver
{
    public function saving(ApartmentExpenseSetting $setting): void
    {
        if ($setting->ExpenseType === ExpenseType::BuildingRepairs) {
            $setting->ChargeTenant = false;
        }
    }
}
