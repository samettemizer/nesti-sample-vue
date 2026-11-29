<?php

namespace App\Domains\PanelUsers\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PanelUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'userId' => $this->resource['userId'],
            'fullName' => $this->resource['fullName'],
            'email' => $this->resource['email'],
            'roles' => $this->resource['roles'],
            'isActive' => $this->whenNotNull($this->resource['isActive'] ?? null),
            'createdAt' => $this->whenNotNull($this->resource['createdAt'] ?? null),
            'apartmentIds' => $this->whenNotNull($this->resource['apartmentIds'] ?? null),
            'apartments' => $this->when(isset($this->resource['apartments']), fn () => PanelUserApartmentResource::collection($this->resource['apartments'])),
            'revokedTokenCount' => $this->whenNotNull($this->resource['revokedTokenCount'] ?? null),
        ];
    }
}
