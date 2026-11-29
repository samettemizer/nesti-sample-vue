<?php

namespace App\Domains\Transactions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MemberBalanceItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'expenseType' => $this->resource['expenseType'],
            'accrualTotal' => $this->resource['accrualTotal'],
            'paymentTotal' => $this->resource['paymentTotal'],
            'balance' => $this->resource['balance'],
        ];
    }
}
