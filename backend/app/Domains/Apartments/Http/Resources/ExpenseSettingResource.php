<?php

namespace App\Domains\Apartments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpenseSettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'expenseType' => $this->resource['expenseType'],
            'defaultAmount' => $this->resource['defaultAmount'],
            'chargeTenant' => $this->resource['chargeTenant'],
            'isActive' => $this->resource['isActive'],
            'updatedAt' => $this->whenNotNull($this->resource['updatedAt'] ?? null),
        ];
    }
}
