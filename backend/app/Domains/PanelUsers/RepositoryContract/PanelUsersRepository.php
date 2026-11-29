<?php

namespace App\Domains\PanelUsers\RepositoryContract;

interface PanelUsersRepository
{
    /**
     * @param array{fullName: string, email: string, password: string, roles: array<array-key, string>, apartmentIds: array<array-key, string>} $input
     * @return array{userId: string, fullName: string, email: string, roles: list<string>, apartmentIds: list<string>, createdAt: string}
     */
    public function createUser(string $actorId, array $input): array;

    /**
     * @param array{apartmentId?: string|null, activeOnly?: bool|string|int|null, search?: string|null, page?: int|numeric-string|null, pageSize?: int|numeric-string|null} $input
     * @return array{
     *     items: list<array{
     *         userId: string, fullName: string, email: string, isActive: bool, createdAt: string,
     *         roles: list<string>, apartments: list<array{apartmentId: string, name: string}>
     *     }>,
     *     totalCount: int, page: int, pageSize: int, totalPages: int
     * }
     */
    public function listUsers(string $actorId, array $input): array;

    /**
     * @param array{userId: string, fullName: string, roles: array<array-key, string>, apartmentIds: array<array-key, string>, isActive?: bool|0|1|'0'|'1'} $input
     * @return array{userId: string, fullName: string, email: string, isActive: bool, roles: list<string>, apartmentIds: list<string>, revokedTokenCount: int}
     */
    public function updateUser(string $actorId, array $input): array;

    /**
     * @param array{userId: string, newPassword: string} $input
     * @return array{userId: string, revokedTokenCount: int}
     */
    public function resetPassword(string $actorId, array $input): array;

    /**
     * @param array{userId: string} $input
     * @return array{userId: string, isActive: false, revokedTokenCount: int}
     */
    public function deactivateUser(string $actorId, array $input): array;

    /**
     * @param array<string, mixed> $input Unused.
     * @return list<array{name: string, description?: string}>
     */
    public function listRoles(string $actorId, array $input): array;
}
