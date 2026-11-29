<?php

namespace App\Domains\PanelUsers\Http\Requests;

use App\Http\Requests\ApiRequest;

final class UpdateUserRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['fullName' => ['required', 'string', 'max:160'], 'isActive' => ['sometimes', 'boolean'], 'roles' => ['required', 'array', 'min:1'], 'roles.*' => ['present', 'string'], 'apartmentIds' => ['required', 'array', 'min:1'], 'apartmentIds.*' => ['required', 'uuid']];
    }

    public function messages(): array
    {
        return ['fullName.required' => 'Full name is required.', 'roles.required' => 'Select at least one role.', 'roles.min' => 'Select at least one role.', 'apartmentIds.required' => 'Select access to at least one apartment.', 'apartmentIds.min' => 'Select access to at least one apartment.'];
    }
}
