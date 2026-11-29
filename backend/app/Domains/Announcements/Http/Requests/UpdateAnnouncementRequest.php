<?php

namespace App\Domains\Announcements\Http\Requests;

use App\Http\Requests\ApiRequest;

class UpdateAnnouncementRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'apartmentId' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:200'],
            'content' => ['required', 'string', 'max:4000'],
            'publishedOn' => ['required', 'date_format:Y-m-d'],
            'expiresOn' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:publishedOn'],
            'isActive' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Announcement title is required.',
            'content.required' => 'Announcement content is required.',
            'expiresOn.after_or_equal' => 'Expiry date cannot be before the publication date.',
        ];
    }
}
