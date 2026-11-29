<?php

namespace App\Domains\Members\Http\Requests;

class MemberExportRequest extends MemberQueryRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['page'], $rules['pageSize']);
        return $rules + ['format' => ['nullable', 'string']];
    }
}
