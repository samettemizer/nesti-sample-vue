<?php

namespace App\Domains\Apartments\Http\Requests;

class UpdateApartmentRequest extends ApartmentRequest
{
    public function rules(): array
    {
        return parent::rules() + ['isActive' => ['sometimes', 'boolean']];
    }
}
