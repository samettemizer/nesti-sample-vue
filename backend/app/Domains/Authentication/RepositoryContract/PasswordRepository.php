<?php

namespace App\Domains\Authentication\RepositoryContract;

use App\Domains\Authentication\Repository\PasswordEloquent;
use Illuminate\Container\Attributes\Bind;

// The package auto-binds only AuthenticationRepository; this second contract names its implementation itself.
#[Bind(PasswordEloquent::class)]
interface PasswordRepository
{
    public function verify(string $userId, string $password): bool;

    public function change(string $userId, string $newPassword): void;
}
