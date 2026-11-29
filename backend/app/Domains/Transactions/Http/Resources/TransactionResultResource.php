<?php

namespace App\Domains\Transactions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResultResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'transactionId' => $this->resource['transactionId'],
            'memberId' => $this->resource['memberId'],
            'fullName' => $this->whenNotNull($this->resource['fullName'] ?? null),
            'unitNumber' => $this->whenNotNull($this->resource['unitNumber'] ?? null),
            'expenseType' => $this->whenNotNull($this->resource['expenseType'] ?? null),
            'direction' => $this->whenNotNull($this->resource['direction'] ?? null),
            'amount' => $this->whenNotNull($this->resource['amount'] ?? null),
            'transactionDate' => $this->whenNotNull($this->resource['transactionDate'] ?? null),
            'dueDate' => $this->whenNotNull($this->resource['dueDate'] ?? null),
            'newBalance' => $this->resource['newBalance'],
            'balanceStatus' => $this->resource['balanceStatus'],
            'isOverdue' => $this->whenNotNull($this->resource['isOverdue'] ?? null),
        ];
    }
}
