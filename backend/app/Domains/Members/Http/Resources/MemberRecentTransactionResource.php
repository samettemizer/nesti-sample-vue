<?php

namespace App\Domains\Members\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MemberRecentTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'transactionDate' => $this->resource['transactionDate'],
            'expenseType' => $this->resource['expenseType'],
            'direction' => $this->resource['direction'],
            'amount' => $this->resource['amount'],
            'periodYear' => $this->whenNotNull($this->resource['periodYear'] ?? null),
            'periodMonth' => $this->whenNotNull($this->resource['periodMonth'] ?? null),
            'dueDate' => $this->whenNotNull($this->resource['dueDate'] ?? null),
            'description' => $this->whenNotNull($this->resource['description'] ?? null),
        ];
    }
}
