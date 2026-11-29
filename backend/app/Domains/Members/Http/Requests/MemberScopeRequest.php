<?php

namespace App\Domains\Members\Http\Requests;

use App\Http\Requests\ApiRequest;

class MemberScopeRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['apartmentId' => ['required', 'uuid']];
    }
}
