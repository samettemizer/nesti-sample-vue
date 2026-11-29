<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TestResource extends JsonResource
{
    /**
     * @return array{success: bool}
     */
    public function toArray(Request $request): array
    {
        return ['success' => true];
    }
}
