<?php

namespace App\Http\Requests;

use App\Domains\Apartments\Enums\HeatingType;
use App\Domains\Members\Enums\ResidentType;
use App\Domains\Transactions\Enums\BalanceStatus;
use App\Domains\Transactions\Enums\ExpenseType;
use App\Domains\Transactions\Enums\TransactionDirection;
use App\Enums\ErrorType;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class ApiRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    protected function prepareForValidation(): void
    {
        $input = $this->all();
        if ($this->isJson() && $this->getContent() !== '') {
            try { json_decode($this->getContent(), true, 512, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { abort(ErrorType::Validation->status(), 'Invalid JSON.'); }
            // Preserve money lexemes before PHP's JSON decoder rounds them to binary floats.
            $raw = preg_replace('/("(?:amount|defaultAmount|dues|fuel|buildingRepairs|otherExpenses)"\s*:\s*)(-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)(?=\s*[,}])/i', '$1"$2"', $this->getContent());
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) { $input = array_replace($input, $decoded); }
        }
        $names = [];
        foreach (array_keys($this->rules()) as $path) {
            foreach (explode('.', $path) as $part) { if ($part !== '*') { $names[strtolower($part)] = $part; } }
        }

        $enums = [
            'heatingType' => [1 => HeatingType::CentralHeating, 2 => HeatingType::IndividualBoiler],
            'residentType' => [1 => ResidentType::Owner, 2 => ResidentType::Tenant],
            'expenseType' => [1 => ExpenseType::Dues, 2 => ExpenseType::Fuel, 3 => ExpenseType::BuildingRepairs, 4 => ExpenseType::OtherExpenses],
            'direction' => [1 => TransactionDirection::Accrual, 2 => TransactionDirection::Payment],
            'balanceStatus' => [0 => BalanceStatus::Balanced, 1 => BalanceStatus::InDebt, 2 => BalanceStatus::InCredit],
        ];
        $enums['expenseTypes'] = $enums['expenseType'];
        $enum = static function ($value, array $values) {
            if (!is_string($value) && !is_int($value)) { return $value; }
            foreach ($values as $number => $case) {
                if ((is_string($value) && strcasecmp($value, $case->value) === 0) || (string) $value === (string) $number) { return $case->value; }
            }
            return $value;
        };
        $normalize = function (array $data) use (&$normalize, $names, $enums, $enum): array {
            $result = [];
            foreach ($data as $key => $value) {
                $key = is_string($key) ? ($names[strtolower($key)] ?? $key) : $key;
                if (is_array($value)) { $value = $normalize($value); }
                if (isset($enums[$key])) {
                    $value = is_array($value) ? array_map(fn ($v) => $enum($v, $enums[$key]), $value) : $enum($value, $enums[$key]);
                }
                if ($this->isMethod('GET') && is_string($value) && in_array($key, ['activeOnly', 'isActive', 'chargeTenant'], true)) {
                    if (strcasecmp($value, 'true') === 0) { $value = true; }
                    elseif (strcasecmp($value, 'false') === 0) { $value = false; }
                }
                $result[$key] = $value;
            }
            return $result;
        };
        $this->replace($normalize($input));
    }

    protected function failedValidation(Validator $validator): never
    {
        $errors = [];
        foreach ($validator->errors()->messages() as $key => $messages) {
            $key = implode('.', array_map(ucfirst(...), explode('.', $key)));
            $errors[$key] = $messages;
        }
        $status = ErrorType::Validation->status();
        throw new HttpResponseException(response()->json([
            'type' => 'https://fuat.local/errors/validation', 'title' => 'Validation error',
            'status' => $status, 'errors' => $errors, 'instance' => $this->getPathInfo(),
            'traceId' => (string) \Illuminate\Support\Str::uuid(),
        ], $status));
    }
}
