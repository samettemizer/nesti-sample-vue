<?php

namespace App\Domains\Authentication\RepositoryContract;

interface AuthenticationRepository
{
    /**
     * @param array{email: string, password: string, _clientIp?: string|null} $input
     * @return array{
     *     accessToken: string, accessTokenExpiresAt: string, refreshToken: string, refreshTokenExpiresAt: string,
     *     userId: string, fullName: string, email: string, roles: list<string>, apartments: list<array{id: string, name: string}>
     * }
     */
    public function login(array $input): array;

    /**
     * @param array{refreshToken: string, _clientIp?: string|null} $input
     * @return array{accessToken: string, accessTokenExpiresAt: string, refreshToken: string, refreshTokenExpiresAt: string}
     */
    public function refreshToken(array $input): array;

    /**
     * @param array{refreshToken?: string|null} $input
     * @return array{revokedTokenCount: int}
     */
    public function logout(string $actorId, array $input): array;

    /**
     * @param array{_roles?: list<string>|null} $input
     * @return array{userId: string, fullName: string, email: string, roles: list<string>, apartments: list<array{id: string, name: string, isActive: bool}>}
     */
    public function getCurrentUser(string $actorId, array $input): array;
}
