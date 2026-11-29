<?php

namespace App\Domains\Announcements\Http\Requests;

use App\Http\Requests\ApiRequest;

class DeleteAnnouncementRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'apartmentId' => ['required', 'uuid'],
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
