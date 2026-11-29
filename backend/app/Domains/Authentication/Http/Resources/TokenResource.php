<?php

namespace App\Domains\Authentication\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TokenResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'accessToken' => $this->resource['accessToken'],
            'accessTokenExpiresAt' => $this->resource['accessTokenExpiresAt'],
            'refreshToken' => $this->resource['refreshToken'],
            'refreshTokenExpiresAt' => $this->resource['refreshTokenExpiresAt'],
        ];
    }
}
