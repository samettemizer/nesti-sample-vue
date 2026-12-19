<?php

namespace App\Domains\Announcements\Http\Requests;

use App\Http\Requests\ApiRequest;

class AnnouncementListRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'apartmentId' => ['required', 'uuid'],
            'activeOnly' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string'],
            'publishedFrom' => ['nullable', 'date_format:Y-m-d'],
            'publishedTo' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:publishedFrom'],
            'page' => ['nullable', 'integer'],
            'pageSize' => ['nullable', 'integer'],
            'sortBy' => ['nullable', 'in:publishedOn,title,createdAt'],
            'sortDirection' => ['nullable', 'in:asc,desc'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Announcement title is required.',
            'content.required' => 'Announcement content is required.',
            'expiresOn.after_or_equal' => 'Expiry date cannot be before the publication date.',
            'publishedTo.after_or_equal' => 'End date cannot be before the start date.',
        ];
    }
}
