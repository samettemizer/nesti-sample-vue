<?php

namespace App\Domains\Transactions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AccrualItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'expenseType' => $this->resource['expenseType'],
            'recordCount' => $this->resource['recordCount'],
            'totalAmount' => $this->resource['totalAmount'],
        ];
    }
}
