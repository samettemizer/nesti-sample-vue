<?php

namespace App\Domains\Transactions\Enums;

enum TransactionDirection: string
{
    case Accrual = 'Accrual';
    case Payment = 'Payment';
}
