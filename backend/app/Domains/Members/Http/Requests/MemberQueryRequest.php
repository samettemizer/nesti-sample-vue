<?php

namespace App\Domains\Members\Http\Requests;

use App\Domains\Members\Enums\ResidentType;
use App\Domains\Transactions\Enums\BalanceStatus;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

class MemberQueryRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'apartmentId' => ['required', 'uuid'],
            'search' => ['nullable', 'string'],
            'residentType' => ['nullable', Rule::enum(ResidentType::class)],
            'balanceStatus' => ['nullable', Rule::enum(BalanceStatus::class)],
            'activeOnly' => ['nullable', 'boolean'],
            'sortBy' => ['nullable', 'string'],
            'sortDirection' => ['nullable', 'string'],
            'page' => ['nullable', 'integer'],
            'pageSize' => ['nullable', 'integer'],
        ];
    }
}
