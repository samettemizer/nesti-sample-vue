<?php

namespace App\Domains\Transactions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'memberId' => $this->resource['memberId'],
            'fullName' => $this->resource['fullName'],
            'unitNumber' => $this->resource['unitNumber'],
            'expenseType' => $this->resource['expenseType'],
            'direction' => $this->resource['direction'],
            'amount' => $this->resource['amount'],
            'transactionDate' => $this->resource['transactionDate'],
            'periodYear' => $this->whenNotNull($this->resource['periodYear'] ?? null),
            'periodMonth' => $this->whenNotNull($this->resource['periodMonth'] ?? null),
            'dueDate' => $this->whenNotNull($this->resource['dueDate'] ?? null),
            'description' => $this->whenNotNull($this->resource['description'] ?? null),
            'recordedAt' => $this->resource['recordedAt'],
        ];
    }
}
