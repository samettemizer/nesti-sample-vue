<?php

namespace App\Domains\Transactions\Http\Requests;

use App\Domains\Transactions\Enums\ExpenseType;
use App\Domains\Transactions\Enums\TransactionDirection;
use App\Http\Requests\ApiRequest;
use App\Support\Api;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CreateTransactionRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'apartmentId' => ['required', 'uuid'],
            'memberId' => ['required', 'uuid', 'not_in:00000000-0000-0000-0000-000000000000'],
            'expenseType' => ['required', Rule::enum(ExpenseType::class)],
            'direction' => ['required', Rule::enum(TransactionDirection::class)],
            'amount' => ['bail', 'required', 'numeric', function (string $attribute, mixed $value, \Closure $fail): void {
                try {
                    $decimal = Api::decimal($value);
                } catch (\InvalidArgumentException) {
                    $fail('The amount is invalid.');
                    return;
                }
                $scale = strlen(explode('.', $decimal, 2)[1] ?? '');
                if (bccomp($decimal, '0', $scale) <= 0) {
                    $fail('The amount must be greater than zero.');
                }
                if (bccomp($decimal, '1000000', $scale) > 0) {
                    $fail("The amount cannot exceed TRY 1,000,000.");
                }
            }],
            'transactionDate' => ['nullable', 'date_format:Y-m-d'],
            'periodYear' => ['nullable', 'integer'],
            'periodMonth' => ['nullable', 'integer'],
            'dueDate' => ['nullable', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $year = $this->input('periodYear');
            $month = $this->input('periodMonth');
            if ($this->input('direction') === TransactionDirection::Accrual->value) {
                if ($year === null) {
                    $validator->errors()->add('periodYear', 'The period year is required for an accrual.');
                }
                if ($month === null) {
                    $validator->errors()->add('periodMonth', 'The period month is required for an accrual.');
                }
            }
            if ($year !== null && $month === null) {
                $validator->errors()->add('periodMonth', 'The period month is required when the period year is provided.');
            }
            if ($month !== null && $year === null) {
                $validator->errors()->add('periodYear', 'The period year is required when the period month is provided.');
            }
            if ($year !== null && $month !== null && ((int) $year < 2000 || (int) $year > 2100 || (int) $month < 1 || (int) $month > 12)) {
                $validator->errors()->add('periodYear', 'Invalid period. The year must be between 2000 and 2100 and the month between 1 and 12.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'memberId.required' => 'A member must be selected.', 'memberId.not_in' => 'A member must be selected.',
            'expenseType.required' => 'Invalid expense type.', 'expenseType.'.\Illuminate\Validation\Rules\Enum::class => 'Invalid expense type.',
            'direction.required' => 'Invalid transaction direction.', 'direction.'.\Illuminate\Validation\Rules\Enum::class => 'Invalid transaction direction.',
            'amount.required' => 'The amount must be greater than zero.',
            'description.max' => 'The description cannot exceed 500 characters.',
        ];
    }
}
