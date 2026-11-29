<?php

namespace App\Domains\PanelUsers\Http\Requests;

use App\Http\Requests\ApiRequest;

final class ResetPasswordRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['newPassword' => ['required', 'string', 'min:10']];
    }

    public function messages(): array
    {
        return ['newPassword.required' => 'Password is required.', 'newPassword.min' => 'Password must be at least 10 characters.'];
    }
}
