<?php

namespace App\Domains\Transactions\Http\Requests;

use App\Domains\Transactions\Enums\ExpenseType;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CreateAccrualRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'apartmentId' => ['required', 'uuid'],
            'year' => ['required', 'integer'], 'month' => ['required', 'integer'],
            'expenseTypes' => ['nullable', 'array', 'min:1'],
            'expenseTypes.*' => ['required', Rule::enum(ExpenseType::class)],
            'dueDate' => ['nullable', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ((int) $this->input('year') < 2000 || (int) $this->input('year') > 2100 || (int) $this->input('month') < 1 || (int) $this->input('month') > 12) {
                $validator->errors()->add('year', 'Invalid accrual period. The year must be between 2000 and 2100 and the month between 1 and 12.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'expenseTypes.min' => 'The expense type list cannot be empty.',
            'expenseTypes.*.required' => 'Invalid expense type.', 'expenseTypes.*.'.\Illuminate\Validation\Rules\Enum::class => 'Invalid expense type.',
            'description.max' => 'The description cannot exceed 500 characters.',
        ];
    }
}
