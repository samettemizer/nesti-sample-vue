<?php

namespace App\Domains\PanelUsers\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PanelUserPageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'items' => PanelUserResource::collection($this->resource['items']),
            'totalCount' => $this->resource['totalCount'],
            'page' => $this->resource['page'],
            'pageSize' => $this->resource['pageSize'],
            'totalPages' => $this->resource['totalPages'],
        ];
    }
}
