<?php

namespace App\Domains\Authentication\Listeners;

use App\Domains\Authentication\Events\RefreshTokenReused;
use App\Domains\Authentication\Models\RefreshToken;

final class RevokeRefreshTokens
{
    /** Revoke the affected user’s remaining refresh tokens when RefreshTokenReused occurs. */
    public function handle(RefreshTokenReused $event): void
    {
        RefreshToken::where('UserId', $event->userId)->whereNull('RevokedAt')->update(['RevokedAt' => now()]);
    }
}
