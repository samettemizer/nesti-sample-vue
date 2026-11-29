<?php

namespace App\Domains\Authentication\Repository;

use App\Domains\Authentication\Events\RefreshTokenReused;
use App\Domains\Authentication\Events\UserAuthenticated;
use App\Domains\Authentication\Models\RefreshToken;
use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\RepositoryContract\AuthenticationRepository;
use App\Domains\Authentication\Services\IdentityPassword;
use App\Domains\Authentication\Services\TokenService;
use App\Enums\ErrorType;
use App\Support\Api;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

final class AuthenticationEloquent implements AuthenticationRepository
{
    public function __construct(private IdentityPassword $passwords, private TokenService $tokens) {}

    public function login(array $input): array
    {
        $result = DB::transaction(function () use ($input) {
            $user = User::where('NormalizedEmail', mb_strtoupper($input['email']))->lockForUpdate()->first();
            if (!$user) {
                return ['error' => 'credentials'];
            }
            if (!$user->IsActive) {
                return ['error' => 'inactive'];
            }
            if ($user->LockoutEnabled && $user->LockoutEnd?->isFuture()) {
                return ['error' => 'locked'];
            }
            if (!$this->passwords->verify($input['password'], $user->PasswordHash)) {
                $user->AccessFailedCount++;
                if ($user->AccessFailedCount >= 5) {
                    $user->LockoutEnd = now()->addMinutes(10);
                    $user->AccessFailedCount = 0;
                }
                $user->ConcurrencyStamp = (string) Str::uuid();
                $user->save();
                return ['error' => 'credentials'];
            }
            $user->AccessFailedCount = 0;
            if ($this->passwords->needsRehash($user->PasswordHash)) {
                $user->PasswordHash = $this->passwords->hash($input['password']);
            }
            $user->ConcurrencyStamp = (string) Str::uuid();
            $user->save();
            $roles = $user->roles()->pluck('Name')->all();
            Event::dispatch(new UserAuthenticated($user->Id, $roles));
            return $this->tokens->generate($user, $roles, $input['_clientIp'] ?? null) + [
                'userId' => $user->Id, 'fullName' => $user->FullName, 'email' => $user->Email ?? '', 'roles' => $roles,
                'apartments' => $this->apartments($user, true),
            ];
        });
        if (isset($result['error'])) {
            match ($result['error']) {
                'inactive' => Api::fail(ErrorType::Forbidden, 'auth.inactive_user', 'Access denied', 'Your account is inactive. Contact an administrator.'),
                'locked' => Api::fail(ErrorType::Forbidden, 'auth.locked_account', 'Access denied', 'The account is temporarily locked after too many failed attempts.'),
                default => Api::fail(ErrorType::Unauthorized, 'auth.invalid_credentials', 'Authentication required', 'Incorrect email or password.'),
            };
        }
        return $result;
    }

    public function refreshToken(array $input): array
    {
        $hash = TokenService::hash($input['refreshToken']);
        $ownerId = RefreshToken::where('TokenHash', $hash)->value('UserId');
        $result = DB::transaction(function () use ($hash, $ownerId, $input) {
            // Every account/token mutation takes the user lock before token locks.
            $user = $ownerId ? User::whereKey($ownerId)->lockForUpdate()->first() : null;
            $record = RefreshToken::where('TokenHash', $hash)->lockForUpdate()->first();
            if (!$record) {
                return ['error' => 'invalid'];
            }
            if ($record->UsedAt !== null) {
                Event::dispatch(new RefreshTokenReused($record->UserId));
                return ['error' => 'invalid'];
            }
            if ($record->RevokedAt !== null || $record->ExpiresAt->lessThanOrEqualTo(now())) {
                return ['error' => 'invalid'];
            }
            if (!$user || !$user->IsActive) {
                return ['error' => 'inactive'];
            }
            $record->UsedAt = now();
            $record->RevokedAt = now();
            return $this->tokens->generate($user, $user->roles()->pluck('Name')->all(), $input['_clientIp'] ?? null, $record);
        });
        // Replay revocations must commit before returning the error response.
        if (isset($result['error'])) {
            if ($result['error'] === 'inactive') {
                Api::fail(ErrorType::Forbidden, 'auth.inactive_user', 'Access denied', 'Your account is inactive.');
            }
            Api::fail(ErrorType::Unauthorized, 'auth.invalid_refresh_token', 'Authentication required', 'The refresh token is invalid or has expired.');
        }
        return $result;
    }

    public function logout(string $actorId, array $input): array
    {
        return DB::transaction(function () use ($actorId, $input) {
            User::whereKey($actorId)->lockForUpdate()->first();
            $query = RefreshToken::where('UserId', $actorId)->notRevoked();
            if (trim($input['refreshToken'] ?? '') !== '') {
                $query->where('TokenHash', TokenService::hash($input['refreshToken']));
            }
            return ['revokedTokenCount' => $query->update(['RevokedAt' => now()])];
        });
    }

    public function getCurrentUser(string $actorId, array $input): array
    {
        $user = User::find($actorId);
        if (!$user) {
            Api::fail(ErrorType::NotFound, 'user.not_found', 'Record not found', 'User record not found.');
        }
        return [
            'userId' => $user->Id, 'fullName' => $user->FullName,
            'email' => $user->Email ?? '',
            'roles' => $input['_roles'] ?? [],
            'apartments' => $this->apartments($user, false)
        ];
    }

    private function apartments(User $user, bool $activeOnly): array
    {
        return $user->apartments()->when($activeOnly, fn ($query) => $query->where('Apartments.IsActive', true))
            ->orderBy('Apartments.Name')->get(['Apartments.Id', 'Apartments.Name', 'Apartments.IsActive'])
            ->map(fn ($row) => $activeOnly ? ['id' => $row->Id, 'name' => $row->Name] : ['id' => $row->Id, 'name' => $row->Name, 'isActive' => (bool) $row->IsActive])->all();
    }
}
