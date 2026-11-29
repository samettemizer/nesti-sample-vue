<?php

namespace App\Domains\Transactions\RepositoryContract;

interface TransactionsRepository
{
    /**
     * Accrual requires both periodYear and periodMonth; payment periods must be supplied together or omitted.
     *
     * @param array{
     *     apartmentId: string, memberId: string, expenseType: 'Dues'|'Fuel'|'BuildingRepairs'|'OtherExpenses',
     *     direction: 'Accrual'|'Payment', amount: string|int|float, transactionDate?: string|null,
     *     periodYear?: int|numeric-string|null, periodMonth?: int|numeric-string|null, dueDate?: string|null, description?: string|null
     * } $input
     * @return array{
     *     transactionId: string, memberId: string, fullName: string, unitNumber: string, expenseType: string, direction: string,
     *     amount: float, transactionDate: string, dueDate?: string, newBalance: float,
     *     balanceStatus: 'Balanced'|'InDebt'|'InCredit', isOverdue: bool
     * }
     */
    public function createTransaction(string $actorId, array $input): array;

    /**
     * @param array{
     *     apartmentId: string, memberId?: string|null, expenseType?: string|null, direction?: string|null,
     *     periodYear?: int|numeric-string|null, periodMonth?: int|numeric-string|null, startDate?: string|null, endDate?: string|null,
     *     page?: int|numeric-string|null, pageSize?: int|numeric-string|null
     * } $input
     * @return array{
     *     page: array{
     *         items: list<array{
     *             id: string, memberId: string, fullName: string, unitNumber: string, expenseType: string, direction: string,
     *             amount: float, transactionDate: string, periodYear?: int, periodMonth?: int, dueDate?: string, description?: string, recordedAt: string
     *         }>,
     *         totalCount: int, page: int, pageSize: int, totalPages: int
     *     },
     *     totalAccrual: float, totalPayment: float
     * }
     */
    public function listTransactions(string $actorId, array $input): array;

    /**
     * @param array{apartmentId: string, transactionId: string} $input
     * @return array{transactionId: string, memberId: string, newBalance: float, balanceStatus: 'Balanced'|'InDebt'|'InCredit'}
     */
    public function deleteTransaction(string $actorId, array $input): array;

    /**
     * @param array{
     *     apartmentId: string, year: int|numeric-string, month: int|numeric-string,
     *     expenseTypes?: array<array-key, 'Dues'|'Fuel'|'BuildingRepairs'|'OtherExpenses'>|null, dueDate?: string|null, description?: string|null
     * } $input
     * @return array{
     *     year: int, month: int, memberCount: int, createdRecordCount: int, skippedRecordCount: int, totalAmount: float,
     *     items: list<array{expenseType: string, recordCount: int, totalAmount: float}>
     * }
     */
    public function createAccrual(string $actorId, array $input): array;

    /**
     * @param array{apartmentId: string} $input
     * @return list<array{memberId: string, fullName: string, unitNumber: string, phoneNumber: string, dueDate: string, daysOverdue: int, balance: float}>
     */
    public function getOverdueBalances(string $actorId, array $input): array;
}
