<?php

namespace App\Domains\Authentication\Events;

final readonly class RefreshTokenReused
{
    public function __construct(public string $userId) {}
}
