<?php

namespace App\Domains\Authentication\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CurrentUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'userId' => $this->resource['userId'],
            'fullName' => $this->resource['fullName'],
            'email' => $this->resource['email'],
            'roles' => $this->resource['roles'],
            'apartments' => CurrentUserApartmentResource::collection($this->resource['apartments']),
        ];
    }
}
