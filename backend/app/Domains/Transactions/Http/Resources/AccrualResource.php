<?php

namespace App\Domains\Transactions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AccrualResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'year' => $this->resource['year'],
            'month' => $this->resource['month'],
            'memberCount' => $this->resource['memberCount'],
            'createdRecordCount' => $this->resource['createdRecordCount'],
            'skippedRecordCount' => $this->resource['skippedRecordCount'],
            'totalAmount' => $this->resource['totalAmount'],
            'items' => AccrualItemResource::collection($this->resource['items']),
        ];
    }
}
