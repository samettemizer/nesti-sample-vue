<?php

namespace App\Domains\PanelUsers\Http\Requests;

use App\Http\Requests\ApiRequest;

final class ListUsersRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['apartmentId' => ['nullable', 'uuid'], 'activeOnly' => ['nullable', 'boolean'], 'search' => ['nullable', 'string'], 'page' => ['nullable', 'integer'], 'pageSize' => ['nullable', 'integer']];
    }

    public function messages(): array
    {
        return [];
    }
}
