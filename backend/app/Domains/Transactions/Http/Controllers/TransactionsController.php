<?php

namespace App\Domains\Transactions\Http\Controllers;

use App\Domains\Transactions\Http\Requests\ApartmentRequest;
use App\Domains\Transactions\Http\Requests\TransactionListRequest;
use App\Domains\Transactions\Http\Requests\CreateTransactionRequest;
use App\Domains\Transactions\Http\Requests\CreateAccrualRequest;
use App\Domains\Transactions\Http\Resources\OverdueBalanceResource;
use App\Domains\Transactions\Http\Resources\TransactionListResource;
use App\Domains\Transactions\Http\Resources\TransactionResultResource;
use App\Domains\Transactions\Http\Resources\AccrualResource;
use App\Domains\Transactions\RepositoryContract\TransactionsRepository;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TransactionsController extends Controller
{
    public function __construct(private readonly TransactionsRepository $repository) {}

    /**
     * Records a single accrual or payment for a member.
     *
     * @return JsonResponse<array{transactionId: string, memberId: string, fullName: string, unitNumber: string, expenseType: string, direction: string, amount: float, transactionDate: string, dueDate?: string, newBalance: float, balanceStatus: string, isOverdue: bool}, 201>
     */
    public function createTransaction(CreateTransactionRequest $request): JsonResponse
    {
        $result = $this->repository->createTransaction($request->attributes->get('actorId'), $request->validated());

        return (new TransactionResultResource($result))->response()->setStatusCode(201)->header('Location', '/transactions/'.$result['transactionId']);
    }

    /**
     * The apartment transaction ledger with filters and totals independent of pagination.
     *
     * @response array{page: array{items: array<int, array{id: string, memberId: string, fullName: string, unitNumber: string, expenseType: string, direction: string, amount: float, transactionDate: string, periodYear?: int, periodMonth?: int, dueDate?: string, description?: string, recordedAt: string}>, totalCount: int, page: int, pageSize: int, totalPages: int}, totalAccrual: float, totalPayment: float}
     */
    public function listTransactions(TransactionListRequest $request): TransactionListResource
    {
        return new TransactionListResource($this->repository->listTransactions($request->attributes->get('actorId'), $request->validated()));
    }

    /**
     * Deletes the transaction and recalculates balances from the persisted ledger.
     *
     * @response array{transactionId: string, memberId: string, newBalance: float, balanceStatus: string}
     */
    public function deleteTransaction(ApartmentRequest $request, string $transactionId): TransactionResultResource
    {
        return new TransactionResultResource($this->repository->deleteTransaction($request->attributes->get('actorId'), ['transactionId' => $transactionId] + $request->validated()));
    }

    /**
     * Creates periodic expense accruals for active members without duplicates.
     *
     * @response array{year: int, month: int, memberCount: int, createdRecordCount: int, skippedRecordCount: int, totalAmount: float, items: array<int, array{expenseType: string, recordCount: int, totalAmount: float}>}
     */
    public function createAccrual(CreateAccrualRequest $request): AccrualResource
    {
        return new AccrualResource($this->repository->createAccrual($request->attributes->get('actorId'), $request->validated()));
    }

    /**
     * Members in debt whose due date is today or earlier.
     *
     * @response array<int, array{memberId: string, fullName: string, unitNumber: string, phoneNumber: string, dueDate: string, daysOverdue: int, balance: float}>
     */
    public function getOverdueBalances(ApartmentRequest $request): AnonymousResourceCollection
    {
        return OverdueBalanceResource::collection($this->repository->getOverdueBalances($request->attributes->get('actorId'), $request->validated()));
    }
}
