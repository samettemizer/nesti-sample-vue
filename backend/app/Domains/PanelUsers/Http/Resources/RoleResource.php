<?php

namespace App\Domains\PanelUsers\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class RoleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->resource['name'],
            'description' => $this->whenNotNull($this->resource['description'] ?? null),
        ];
    }
}
