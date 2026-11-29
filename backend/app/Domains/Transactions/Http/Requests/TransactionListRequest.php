<?php

namespace App\Domains\Transactions\Http\Requests;

use App\Http\Requests\ApiRequest;

class TransactionListRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'apartmentId' => ['required', 'uuid'], 'memberId' => ['nullable', 'uuid'],
            'expenseType' => ['nullable', 'string'], 'direction' => ['nullable', 'string'],
            'startDate' => ['nullable', 'date_format:Y-m-d'], 'endDate' => ['nullable', 'date_format:Y-m-d'],
            'periodYear' => ['nullable', 'integer'], 'periodMonth' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer'], 'pageSize' => ['nullable', 'integer'],
        ];
    }
}
