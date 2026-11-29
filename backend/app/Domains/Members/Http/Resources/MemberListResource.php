<?php

namespace App\Domains\Members\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MemberListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $page = $this->resource['page'];

        return [
            'page' => [
                'items' => MemberResource::collection($page['items']),
                'totalCount' => $page['totalCount'],
                'page' => $page['page'],
                'pageSize' => $page['pageSize'],
                'totalPages' => $page['totalPages'],
            ],
            'totalDebt' => $this->resource['totalDebt'],
            'totalCredit' => $this->resource['totalCredit'],
            'debtorCount' => $this->resource['debtorCount'],
            'creditorCount' => $this->resource['creditorCount'],
        ];
    }
}
