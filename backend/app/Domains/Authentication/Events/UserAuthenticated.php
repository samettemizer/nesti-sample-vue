<?php

namespace App\Domains\Authentication\Events;

final readonly class UserAuthenticated
{
    /** @param list<string> $roles */
    public function __construct(public string $userId, public array $roles) {}
}
