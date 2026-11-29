<?php

namespace App\Domains\PanelUsers\Http\Requests;

use App\Http\Requests\ApiRequest;

final class CreateUserRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        if (is_string($this->input('email'))) {
            $this->merge(['email' => trim($this->input('email'))]);
        }
    }

    public function rules(): array
    {
        return ['fullName' => ['required', 'string', 'max:160'], 'email' => ['required', 'string', 'email'], 'password' => ['required', 'string', 'min:10'], 'roles' => ['required', 'array', 'min:1'], 'roles.*' => ['present', 'string'], 'apartmentIds' => ['required', 'array', 'min:1'], 'apartmentIds.*' => ['required', 'uuid']];
    }

    public function messages(): array
    {
        return ['fullName.required' => 'Full name is required.', 'email.required' => 'Email address is required.', 'email.email' => 'Enter a valid email address.', 'password.required' => 'Password is required.', 'password.min' => 'Password must be at least 10 characters.', 'roles.required' => 'Select at least one role.', 'roles.min' => 'Select at least one role.', 'apartmentIds.required' => 'Select access to at least one apartment.', 'apartmentIds.min' => 'Select access to at least one apartment.'];
    }
}
