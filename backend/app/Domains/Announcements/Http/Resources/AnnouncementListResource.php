<?php

namespace App\Domains\Announcements\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AnnouncementListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'items' => AnnouncementResource::collection($this->resource['items']),
            'totalCount' => $this->resource['totalCount'],
            'page' => $this->resource['page'],
            'pageSize' => $this->resource['pageSize'],
            'totalPages' => $this->resource['totalPages'],
        ];
    }
}
