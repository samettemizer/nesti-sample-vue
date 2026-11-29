<?php

namespace App\Domains\Transactions\Enums;

enum ExpenseType: string
{
    case Dues = 'Dues';
    case Fuel = 'Fuel';
    case BuildingRepairs = 'BuildingRepairs';
    case OtherExpenses = 'OtherExpenses';
}
