<?php

namespace App\Domains\Authentication\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class LoginResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'accessToken' => $this->resource['accessToken'],
            'accessTokenExpiresAt' => $this->resource['accessTokenExpiresAt'],
            'refreshToken' => $this->resource['refreshToken'],
            'refreshTokenExpiresAt' => $this->resource['refreshTokenExpiresAt'],
            'userId' => $this->resource['userId'],
            'fullName' => $this->resource['fullName'],
            'email' => $this->resource['email'],
            'roles' => $this->resource['roles'],
            'apartments' => LoginApartmentResource::collection($this->resource['apartments']),
        ];
    }
}
