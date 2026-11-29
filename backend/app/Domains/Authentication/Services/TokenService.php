<?php

namespace App\Domains\Authentication\Services;

use App\Domains\Authentication\Models\RefreshToken;
use App\Domains\Authentication\Models\User;
use Illuminate\Support\Str;

final class TokenService
{

    public function generate(User $user, array $roles, ?string $clientIp = null, ?RefreshToken $previous = null): array
    {
        $now = now()->utc();
        $accessExpires = $now->copy()->addMinutes((int) config('fuat.auth.access_minutes', 15));
        $refreshExpires = $now->copy()->addDays((int) config('fuat.auth.refresh_days', 14));
        $accessToken = $user->createToken('panel', array_map(fn (string $role) => 'roles:'.$role, $roles), $accessExpires)->plainTextToken;
        $refreshToken = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $record = RefreshToken::create([
            'Id' => (string) Str::uuid(), 'UserId' => $user->Id, 'TokenHash' => self::hash($refreshToken),
            'ExpiresAt' => $refreshExpires, 'CreatedAt' => $now, 'ClientIp' => $clientIp,
        ]);
        if ($previous !== null) {
            $previous->ReplacedByTokenId = $record->Id;
            $previous->save();
        }
        return ['accessToken' => $accessToken, 'accessTokenExpiresAt' => $accessExpires->toISOString(), 'refreshToken' => $refreshToken, 'refreshTokenExpiresAt' => $refreshExpires->toISOString()];
    }


    public static function hash(string $token): string
    {
        return base64_encode(hash('sha256', $token, true));
    }
}
