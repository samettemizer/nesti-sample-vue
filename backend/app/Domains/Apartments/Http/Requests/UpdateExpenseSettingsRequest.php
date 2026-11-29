<?php

namespace App\Domains\Apartments\Http\Requests;

use App\Domains\Transactions\Enums\ExpenseType;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

class UpdateExpenseSettingsRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'list', 'min:1', function (string $attribute, mixed $value, \Closure $fail) {
                if (is_array($value)) {
                    $types = array_column($value, 'expenseType');
                    if (count($types) !== count(array_unique($types, SORT_REGULAR))) {
                        $fail('The same expense type cannot be submitted more than once.');
                    }
                }
            }],
            'items.*' => ['array'],
            'items.*.expenseType' => ['required', Rule::enum(ExpenseType::class)],
            'items.*.defaultAmount' => ['sometimes', 'numeric', 'min:0', 'max:1000000'],
            'items.*.chargeTenant' => ['sometimes', 'boolean'],
            'items.*.isActive' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'At least one expense item is required.',
            'items.min' => 'At least one expense item is required.',
            'items.*.expenseType.required' => 'Invalid expense type.',
            'items.*.expenseType.'.\Illuminate\Validation\Rules\Enum::class => 'Invalid expense type.',
            'items.*.defaultAmount.min' => 'Amount cannot be negative.',
            'items.*.defaultAmount.max' => 'Amount is larger than expected.',
        ];
    }
}
