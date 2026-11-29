<?php

namespace App\Domains\Transactions\Http\Requests;

use App\Http\Requests\ApiRequest;

class ApartmentRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['apartmentId' => ['required', 'uuid']];
    }
}
