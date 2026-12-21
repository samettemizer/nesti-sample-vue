<?php

namespace App\Domains\Authentication\Http\Requests;

use App\Domains\Authentication\RepositoryContract\PasswordRepository;
use App\Domains\Authentication\Services\IdentityPassword;
use App\Http\Requests\ApiRequest;
use Closure;
use Illuminate\Validation\Validator;

class ChangePasswordRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'currentPassword' => ['required', 'string'],
            'newPassword' => [
                'required',
                'string',
                'different:currentPassword',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    foreach (app(IdentityPassword::class)->errors((string) $value) as $message) {
                        $fail($message);
                    }
                },
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('currentPassword')) {
                    return;
                }
                $userId = (string) $this->attributes->get('actorId');
                if (! app(PasswordRepository::class)->verify($userId, (string) $this->input('currentPassword'))) {
                    $validator->errors()->add('currentPassword', 'The current password is incorrect.');
                }
            },
        ];
    }
}
