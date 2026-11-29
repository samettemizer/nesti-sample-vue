<?php

namespace App\Domains\Authentication\Http\Requests;

use App\Http\Requests\ApiRequest;

final class LoginRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email', 'max:256'], 'password' => ['required', 'string', 'max:128']];
    }

    public function messages(): array
    {
        return ['email.required' => 'Email is required.', 'email.email' => 'Enter a valid email address.', 'password.required' => 'Password is required.'];
    }
}
