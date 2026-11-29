<?php

namespace App\Domains\Apartments\RepositoryContract;

interface ApartmentsRepository
{
    /**
     * @param array{
     *     name: string, heatingType: 'CentralHeating'|'IndividualBoiler', paymentDueDay: int|numeric-string,
     *     address?: string|null, whatsAppNumber?: string|null,
     *     expenseAmounts?: array{dues?: string|int|float, fuel?: string|int|float, buildingRepairs?: string|int|float, otherExpenses?: string|int|float}|null
     * } $input
     * @return array{id: string, name: string, heatingType: string, paymentDueDay: int, createdAt: string}
     */
    public function createApartment(string $actorId, array $input): array;

    /**
     * @param array<string, mixed> $input Unused.
     * @return list<array{
     *     id: string, name: string, address?: string, heatingType: string, whatsAppNumber?: string,
     *     paymentDueDay: int, isActive: bool, memberCount: int, totalDebt: float, totalCredit: float
     * }>
     */
    public function listApartments(string $actorId, array $input): array;

    /**
     * @param array{apartmentId: string} $input
     * @return array{
     *     id: string, name: string, address?: string, heatingType: string, whatsAppNumber?: string,
     *     paymentDueDay: int, isActive: bool, memberCount: int, totalDebt: float, createdAt: string,
     *     expenseSettings: list<array{expenseType: string, defaultAmount: float, chargeTenant: bool, isActive: bool}>
     * }
     */
    public function getApartment(string $actorId, array $input): array;

    /**
     * @param array{
     *     apartmentId: string, name: string, heatingType: 'CentralHeating'|'IndividualBoiler', paymentDueDay: int|numeric-string,
     *     address?: string|null, whatsAppNumber?: string|null, isActive?: bool|0|1|'0'|'1'
     * } $input
     * @return array{id: string, name: string, heatingType: string, whatsAppNumber?: string, paymentDueDay: int, isActive: bool, fuelAmountReset: bool}
     */
    public function updateApartment(string $actorId, array $input): array;

    /**
     * @param array{apartmentId: string} $input
     * @return array{
     *     apartmentId: string, heatingType: string,
     *     items: list<array{expenseType: string, defaultAmount: float, chargeTenant: bool, isActive: bool, updatedAt: string}>
     * }
     */
    public function getExpenseSettings(string $actorId, array $input): array;

    /**
     * @param array{
     *     apartmentId: string,
     *     items: list<array{
     *         expenseType: 'Dues'|'Fuel'|'BuildingRepairs'|'OtherExpenses', defaultAmount?: string|int|float,
     *         chargeTenant?: bool|0|1|'0'|'1', isActive?: bool|0|1|'0'|'1'
     *     }>
     * } $input
     * @return array{
     *     apartmentId: string, heatingType: string,
     *     items: list<array{expenseType: string, defaultAmount: float, chargeTenant: bool, isActive: bool, updatedAt: string}>
     * }
     */
    public function updateExpenseSettings(string $actorId, array $input): array;
}
