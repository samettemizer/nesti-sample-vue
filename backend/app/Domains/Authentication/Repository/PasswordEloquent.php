<?php

namespace App\Domains\Authentication\Repository;

use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\RepositoryContract\PasswordRepository;
use App\Domains\Authentication\Services\IdentityPassword;
use Illuminate\Support\Str;

final class PasswordEloquent implements PasswordRepository
{
    public function __construct(private IdentityPassword $identity) {}

    public function verify(string $userId, string $password): bool
    {
        $hash = User::query()->whereKey($userId)->value('PasswordHash');

        return is_string($hash) && $this->identity->verify($password, $hash);
    }

    public function change(string $userId, string $newPassword): void
    {
        User::query()->whereKey($userId)->update([
            'PasswordHash' => $this->identity->hash($newPassword),
            'SecurityStamp' => (string) Str::uuid(),
            'ConcurrencyStamp' => (string) Str::uuid(),
        ]);
    }
}
