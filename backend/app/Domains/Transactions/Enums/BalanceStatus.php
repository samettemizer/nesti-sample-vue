<?php

namespace App\Domains\Transactions\Enums;

enum BalanceStatus: string
{
    case Balanced = 'Balanced';
    case InDebt = 'InDebt';
    case InCredit = 'InCredit';
}
