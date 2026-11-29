<?php

namespace App\Domains\Members\Http\Resources;

use App\Domains\Transactions\Http\Resources\MemberBalanceItemResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'firstName' => $this->resource['firstName'],
            'lastName' => $this->resource['lastName'],
            'unitNumber' => $this->resource['unitNumber'],
            'phoneNumber' => $this->resource['phoneNumber'],
            'residentType' => $this->resource['residentType'],
            'isActive' => $this->resource['isActive'],
            'apartmentId' => $this->whenNotNull($this->resource['apartmentId'] ?? null),
            'fullName' => $this->whenNotNull($this->resource['fullName'] ?? null),
            'ownerFullName' => $this->whenNotNull($this->resource['ownerFullName'] ?? null),
            'ownerPhoneNumber' => $this->whenNotNull($this->resource['ownerPhoneNumber'] ?? null),
            'email' => $this->whenNotNull($this->resource['email'] ?? null),
            'notes' => $this->whenNotNull($this->resource['notes'] ?? null),
            'createdAt' => $this->whenNotNull($this->resource['createdAt'] ?? null),
            'updatedAt' => $this->whenNotNull($this->resource['updatedAt'] ?? null),
            'accrualTotal' => $this->whenNotNull($this->resource['accrualTotal'] ?? null),
            'paymentTotal' => $this->whenNotNull($this->resource['paymentTotal'] ?? null),
            'balance' => $this->whenNotNull($this->resource['balance'] ?? null),
            'balanceStatus' => $this->whenNotNull($this->resource['balanceStatus'] ?? null),
            'earliestDueDate' => $this->whenNotNull($this->resource['earliestDueDate'] ?? null),
            'isOverdue' => $this->whenNotNull($this->resource['isOverdue'] ?? null),
            'items' => $this->when(isset($this->resource['items']), fn () => MemberBalanceItemResource::collection($this->resource['items'])),
            'recentTransactions' => $this->when(isset($this->resource['recentTransactions']), fn () => MemberRecentTransactionResource::collection($this->resource['recentTransactions'])),
        ];
    }
}
