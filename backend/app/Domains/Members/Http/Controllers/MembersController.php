<?php

namespace App\Domains\Members\Http\Controllers;

use App\Domains\Members\Http\Requests\MemberExportRequest;
use App\Domains\Members\Http\Requests\MemberScopeRequest;
use App\Domains\Members\Http\Requests\MemberQueryRequest;
use App\Domains\Members\Http\Requests\MemberWriteRequest;
use App\Domains\Members\Http\Resources\MemberListResource;
use App\Domains\Members\Http\Resources\MemberResource;
use App\Domains\Members\RepositoryContract\MembersRepository;
use App\Domains\Members\Services\MemberExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class MembersController
{
    public function __construct(private readonly MembersRepository $members) {}

    /**
     * Adds a new member to the apartment.
     * @return JsonResponse<array{id: string, firstName: string, lastName: string, unitNumber: string, phoneNumber: string, residentType: 'Owner'|'Tenant', isActive: bool, createdAt: string}, 201>
     */
    public function createMember(MemberWriteRequest $request): JsonResponse
    {
        $input = $request->validated() + ['apartmentId' => '00000000-0000-0000-0000-000000000000'];
        $result = $this->members->createMember($request->attributes->get('actorId'), $input);
        return (new MemberResource($result))->response()->setStatusCode(201)->header('Location', '/members/'.$result['id']);
    }

    /**
     * Lists filtered members and summarizes balances across all matching members.
     * @response array{page: array{items: array<int, array{id: string, firstName: string, lastName: string, fullName: string, unitNumber: string, phoneNumber: string, residentType: 'Owner'|'Tenant', ownerFullName?: string, isActive: bool, accrualTotal: float, paymentTotal: float, balance: float, balanceStatus: 'Balanced'|'InDebt'|'InCredit', earliestDueDate?: string, isOverdue: bool}>, totalCount: int, page: int, pageSize: int, totalPages: int}, totalDebt: float, totalCredit: float, debtorCount: int, creditorCount: int}
     */
    public function listMembers(MemberQueryRequest $request): MemberListResource
    {
        return new MemberListResource($this->members->listMembers($request->attributes->get('actorId'), $request->validated()));
    }

    /**
     * Downloads up to 5000 members as an XLSX or English PDF file.
     * @return Response<string, 200>
     */
    public function exportMembers(MemberExportRequest $request, MemberExportService $exports): Response
    {
        $data = $this->members->exportMembers($request->attributes->get('actorId'), $request->validated());
        $file = $exports->generate($data);
        return response($file['bytes'], 200, [
            'Content-Type' => $file['contentType'],
            'Content-Disposition' => 'attachment; filename="'.$file['fileName'].'"',
        ]);
    }

    /**
     * Returns member details with balance items and the ten most recent transactions.
     * @response array{id: string, apartmentId: string, firstName: string, lastName: string, fullName: string, unitNumber: string, phoneNumber: string, residentType: 'Owner'|'Tenant', ownerFullName?: string, ownerPhoneNumber?: string, email?: string, notes?: string, isActive: bool, createdAt: string, updatedAt?: string, accrualTotal: float, paymentTotal: float, balance: float, balanceStatus: 'Balanced'|'InDebt'|'InCredit', earliestDueDate?: string, isOverdue: bool, items: array<int, array{expenseType: string, accrualTotal: float, paymentTotal: float, balance: float}>, recentTransactions: array<int, array{transactionDate: string, expenseType: string, direction: string, amount: float, periodYear?: int, periodMonth?: int, dueDate?: string, description?: string}>}
     */
    public function getMember(MemberScopeRequest $request, string $memberId): MemberResource
    {
        return new MemberResource($this->members->getMember($request->attributes->get('actorId'), $request->validated() + ['memberId' => $memberId]));
    }

    /**
     * Updates the member profile and active status.
     * @response array{id: string, firstName: string, lastName: string, unitNumber: string, phoneNumber: string, residentType: 'Owner'|'Tenant', ownerFullName?: string, ownerPhoneNumber?: string, email?: string, isActive: bool, updatedAt?: string}
     */
    public function updateMember(MemberWriteRequest $request, string $memberId): MemberResource
    {
        $input = $request->validated() + ['memberId' => $memberId, 'apartmentId' => '00000000-0000-0000-0000-000000000000'];
        return new MemberResource($this->members->updateMember($request->attributes->get('actorId'), $input));
    }

    /**
     * Deactivates the member while preserving transactions and balances.
     * @return array{id: string, isActive: bool}
     */
    public function deactivateMember(MemberScopeRequest $request, string $memberId): array
    {
        return $this->members->deactivateMember($request->attributes->get('actorId'), $request->validated() + ['memberId' => $memberId]);
    }
}
