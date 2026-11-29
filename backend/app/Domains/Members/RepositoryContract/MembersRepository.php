<?php

namespace App\Domains\Members\RepositoryContract;

interface MembersRepository
{
    /**
     * @param array{
     *     apartmentId: string, firstName: string, lastName: string, unitNumber: string, phoneNumber: string,
     *     residentType: 'Owner'|'Tenant', ownerFullName?: string|null, ownerPhoneNumber?: string|null, email?: string|null, notes?: string|null
     * } $input
     * @return array{id: string, firstName: string, lastName: string, unitNumber: string, phoneNumber: string, residentType: 'Owner'|'Tenant', isActive: bool, createdAt: string}
     */
    public function createMember(string $actorId, array $input): array;

    /**
     * @param array{
     *     apartmentId: string, search?: string|null, residentType?: 'Owner'|'Tenant'|null, activeOnly?: bool|string|int|null,
     *     balanceStatus?: 'Balanced'|'InDebt'|'InCredit'|null, sortBy?: string|null, sortDirection?: string|null,
     *     page?: int|numeric-string|null, pageSize?: int|numeric-string|null
     * } $input
     * @return array{
     *     page: array{
     *         items: list<array{
     *             id: string, firstName: string, lastName: string, fullName: string, unitNumber: string, phoneNumber: string,
     *             residentType: 'Owner'|'Tenant', ownerFullName?: string, isActive: bool,
     *             accrualTotal: float, paymentTotal: float, balance: float, balanceStatus: 'Balanced'|'InDebt'|'InCredit',
     *             earliestDueDate?: string, isOverdue: bool
     *         }>,
     *         totalCount: int, page: int, pageSize: int, totalPages: int
     *     },
     *     totalDebt: float, totalCredit: float, debtorCount: int, creditorCount: int
     * }
     */
    public function listMembers(string $actorId, array $input): array;

    /**
     * Returns at most 5000 rows; page and pageSize do not limit exports.
     *
     * @param array{
     *     apartmentId: string, format?: string|null, search?: string|null, residentType?: 'Owner'|'Tenant'|null,
     *     activeOnly?: bool|string|int|null, balanceStatus?: 'Balanced'|'InDebt'|'InCredit'|null,
     *     sortBy?: string|null, sortDirection?: string|null, page?: int|numeric-string|null, pageSize?: int|numeric-string|null
     * } $input
     * @return array{
     *     apartmentName: string, format: 'xlsx'|'pdf',
     *     rows: list<array{
     *         id: string, firstName: string, lastName: string, fullName: string, unitNumber: string, phoneNumber: string,
     *         residentType: 'Owner'|'Tenant', ownerFullName?: string, isActive: bool,
     *         accrualTotal: float, paymentTotal: float, balance: float, balanceStatus: 'Balanced'|'InDebt'|'InCredit',
     *         earliestDueDate?: string, isOverdue: bool
     *     }>
     * }
     */
    public function exportMembers(string $actorId, array $input): array;

    /**
     * @param array{apartmentId: string, memberId: string} $input
     * @return array{
     *     id: string, apartmentId: string, firstName: string, lastName: string, fullName: string, unitNumber: string, phoneNumber: string,
     *     residentType: 'Owner'|'Tenant', ownerFullName?: string, ownerPhoneNumber?: string, email?: string, notes?: string,
     *     isActive: bool, createdAt: string, updatedAt?: string, accrualTotal: float, paymentTotal: float,
     *     balance: float, balanceStatus: 'Balanced'|'InDebt'|'InCredit', earliestDueDate?: string, isOverdue: bool,
     *     items: list<array{expenseType: string, accrualTotal: float, paymentTotal: float, balance: float}>,
     *     recentTransactions: list<array{
     *         transactionDate: string, expenseType: string, direction: string, amount: float,
     *         periodYear?: int, periodMonth?: int, dueDate?: string, description?: string
     *     }>
     * }
     */
    public function getMember(string $actorId, array $input): array;

    /**
     * @param array{
     *     apartmentId: string, memberId: string, firstName: string, lastName: string, unitNumber: string, phoneNumber: string,
     *     residentType: 'Owner'|'Tenant', ownerFullName?: string|null, ownerPhoneNumber?: string|null,
     *     email?: string|null, notes?: string|null, isActive?: bool|0|1|'0'|'1'
     * } $input
     * @return array{
     *     id: string, firstName: string, lastName: string, unitNumber: string, phoneNumber: string, residentType: 'Owner'|'Tenant',
     *     ownerFullName?: string, ownerPhoneNumber?: string, email?: string, isActive: bool, updatedAt?: string
     * }
     */
    public function updateMember(string $actorId, array $input): array;

    /**
     * @param array{apartmentId: string, memberId: string} $input
     * @return array{id: string, isActive: false}
     */
    public function deactivateMember(string $actorId, array $input): array;
}
