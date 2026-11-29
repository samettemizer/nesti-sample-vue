<?php

namespace App\Domains\Transactions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $page = $this->resource['page'];

        return [
            'page' => [
                'items' => TransactionResource::collection($page['items']),
                'totalCount' => $page['totalCount'],
                'page' => $page['page'],
                'pageSize' => $page['pageSize'],
                'totalPages' => $page['totalPages'],
            ],
            'totalAccrual' => $this->resource['totalAccrual'],
            'totalPayment' => $this->resource['totalPayment'],
        ];
    }
}
