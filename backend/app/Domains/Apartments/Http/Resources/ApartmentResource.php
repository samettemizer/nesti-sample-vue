<?php

namespace App\Domains\Apartments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApartmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'name' => $this->resource['name'],
            'address' => $this->whenNotNull($this->resource['address'] ?? null),
            'heatingType' => $this->resource['heatingType'],
            'whatsAppNumber' => $this->whenNotNull($this->resource['whatsAppNumber'] ?? null),
            'paymentDueDay' => $this->resource['paymentDueDay'],
            'currency' => $this->whenNotNull(isset($this->resource['currency']) ? (string) $this->resource['currency'] : null),
            'isActive' => $this->whenNotNull($this->resource['isActive'] ?? null),
            'createdAt' => $this->whenNotNull($this->resource['createdAt'] ?? null),
            'memberCount' => $this->whenNotNull($this->resource['memberCount'] ?? null),
            'totalDebt' => $this->whenNotNull($this->resource['totalDebt'] ?? null),
            'totalCredit' => $this->whenNotNull($this->resource['totalCredit'] ?? null),
            'fuelAmountReset' => $this->whenNotNull($this->resource['fuelAmountReset'] ?? null),
            'expenseSettings' => $this->when(isset($this->resource['expenseSettings']), fn () => ExpenseSettingResource::collection($this->resource['expenseSettings'])),
        ];
    }
}
