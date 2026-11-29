<?php

namespace App\Domains\Apartments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpenseSettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'apartmentId' => $this->resource['apartmentId'],
            'heatingType' => $this->resource['heatingType'],
            'items' => ExpenseSettingResource::collection($this->resource['items']),
        ];
    }
}
