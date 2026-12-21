<?php

namespace App\Domains\Apartments\Http\Requests;

use App\Domains\Apartments\Enums\Currency;
use App\Domains\Apartments\Enums\HeatingType;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

class ApartmentRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'address' => ['nullable', 'string', 'max:400'],
            'heatingType' => ['required', Rule::enum(HeatingType::class)],
            'paymentDueDay' => ['required', 'integer', 'between:1,28'],
            'currency' => ['sometimes', 'string', Rule::in(array_column(Currency::cases(), 'value'))],
            'whatsAppNumber' => ['nullable', 'string', function (string $attribute, mixed $value, \Closure $fail) {
                if (is_string($value) && trim($value) !== '' && preg_match('/^[1-9][0-9]{9}$/D', $value) !== 1) {
                    $fail('Apartment WhatsApp number must contain 10 digits without a leading zero.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Apartment name is required.',
            'heatingType.required' => 'Invalid heating type.',
            'heatingType.'.\Illuminate\Validation\Rules\Enum::class => 'Invalid heating type.',
            'paymentDueDay.required' => 'Payment due day must be between 1 and 28.',
            'paymentDueDay.between' => 'Payment due day must be between 1 and 28.',
            'currency.string' => 'Invalid currency.',
            'currency.in' => 'Invalid currency.',
        ];
    }
}
