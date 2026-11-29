<?php

namespace App\Domains\Authentication\Http\Requests;

use App\Http\Requests\ApiRequest;

final class RefreshTokenRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['refreshToken' => ['required', 'string', 'max:200']];
    }

    public function messages(): array
    {
        return ['refreshToken.required' => 'Refresh token is required.'];
    }
}
