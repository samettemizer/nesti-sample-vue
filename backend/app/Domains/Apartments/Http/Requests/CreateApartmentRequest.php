<?php

namespace App\Domains\Apartments\Http\Requests;

class CreateApartmentRequest extends ApartmentRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'expenseAmounts' => ['nullable', 'array'],
            'expenseAmounts.dues' => ['sometimes', 'numeric', 'min:0'],
            'expenseAmounts.fuel' => ['sometimes', 'numeric', 'min:0'],
            'expenseAmounts.buildingRepairs' => ['sometimes', 'numeric', 'min:0'],
            'expenseAmounts.otherExpenses' => ['sometimes', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'expenseAmounts.dues.min' => 'Dues amount cannot be negative.',
            'expenseAmounts.fuel.min' => 'Fuel amount cannot be negative.',
            'expenseAmounts.buildingRepairs.min' => 'Building repairs amount cannot be negative.',
            'expenseAmounts.otherExpenses.min' => 'Other expenses amount cannot be negative.',
        ];
    }
}
