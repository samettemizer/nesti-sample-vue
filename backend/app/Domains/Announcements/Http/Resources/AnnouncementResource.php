<?php

namespace App\Domains\Announcements\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AnnouncementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'apartmentId' => $this->resource['apartmentId'],
            'title' => $this->resource['title'],
            'content' => $this->resource['content'],
            'publishedOn' => $this->resource['publishedOn'],
            'expiresOn' => $this->whenNotNull($this->resource['expiresOn'] ?? null),
            'isActive' => $this->resource['isActive'],
            'createdAt' => $this->whenNotNull($this->resource['createdAt'] ?? null),
        ];
    }
}
