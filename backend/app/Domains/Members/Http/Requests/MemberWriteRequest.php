<?php

namespace App\Domains\Members\Http\Requests;

use App\Domains\Members\Enums\ResidentType;
use App\Http\Requests\ApiRequest;
use App\Support\Api;
use Closure;
use Illuminate\Validation\Rule;

class MemberWriteRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'apartmentId' => ['sometimes', 'uuid'],
            'firstName' => ['required', 'string', 'max:80'],
            'lastName' => ['required', 'string', 'max:80'],
            'unitNumber' => ['required', 'string', 'max:10'],
            'phoneNumber' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (is_string($value) && Api::phone($value) === null) {
                    $fail('Mobile phone must contain 10 digits without a leading zero.');
                }
            }],
            'residentType' => ['required', Rule::enum(ResidentType::class)],
            'ownerFullName' => ['nullable', 'required_if:residentType,'.ResidentType::Tenant->value, 'string', 'max:160'],
            'ownerPhoneNumber' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (is_string($value) && trim($value) !== '' && Api::phone($value) === null) {
                    $fail('Owner mobile phone must contain 10 digits without a leading zero.');
                }
            }],
            'email' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                // FluentValidation's default email check only requires an interior @.
                if (is_string($value) && trim($value) !== '' && (!str_contains($value, '@') || str_starts_with($value, '@') || str_ends_with($value, '@'))) {
                    $fail('Invalid email address.');
                }
            }, Rule::when(fn ($input) => is_string($input->email) && trim($input->email) !== '', ['max:256'])],
            'notes' => ['nullable', 'string', 'max:1000'],
            ...($this->isMethod('PUT') ? ['isActive' => ['sometimes', 'boolean']] : []),
        ];
    }

    public function messages(): array
    {
        return [
            'firstName.required' => 'Member first name is required.',
            'lastName.required' => 'Member last name is required.',
            'unitNumber.required' => 'Unit number is required.',
            'phoneNumber.required' => 'Mobile phone is required.',
            'residentType.required' => 'Invalid resident type.',
            'residentType.'.\Illuminate\Validation\Rules\Enum::class => 'Invalid resident type.',
            'ownerFullName.required_if' => 'Owner information is required for a tenant.',
        ];
    }
}
