<?php

namespace App\Domains\Authentication\Http\Requests;

use App\Http\Requests\ApiRequest;

final class LogoutRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['refreshToken' => ['nullable', 'string', 'max:200']];
    }

    public function messages(): array
    {
        return [];
    }
}
