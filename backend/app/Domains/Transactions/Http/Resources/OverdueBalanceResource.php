<?php

namespace App\Domains\Transactions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OverdueBalanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'memberId' => $this->resource['memberId'],
            'fullName' => $this->resource['fullName'],
            'unitNumber' => $this->resource['unitNumber'],
            'phoneNumber' => $this->resource['phoneNumber'],
            'dueDate' => $this->resource['dueDate'],
            'daysOverdue' => $this->resource['daysOverdue'],
            'balance' => $this->resource['balance'],
        ];
    }
}
