<?php

namespace App\Domains\Apartments\Http\Controllers;

use App\Domains\Apartments\Http\Requests\UpdateApartmentRequest;
use App\Domains\Apartments\Http\Requests\CreateApartmentRequest;
use App\Domains\Apartments\Http\Requests\UpdateExpenseSettingsRequest;
use App\Domains\Apartments\Http\Resources\ApartmentResource;
use App\Domains\Apartments\Http\Resources\ExpenseSettingsResource;
use App\Domains\Apartments\RepositoryContract\ApartmentsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ApartmentsController
{
    public function __construct(private readonly ApartmentsRepository $repository) {}

    /**
     * Creates an apartment.
     * @return JsonResponse<array{id: string, name: string, heatingType: string, paymentDueDay: int, createdAt: string}, 201>
     */
    public function createApartment(CreateApartmentRequest $request): JsonResponse
    {
        $result = $this->repository->createApartment($request->attributes->get('actorId'), $request->validated());
        return (new ApartmentResource($result))->response()->setStatusCode(201)->header('Location', '/apartments/'.$result['id']);
    }

    /**
     * Lists apartments accessible to the user.
     * @response array<int, array{id: string, name: string, address?: string, heatingType: string, whatsAppNumber?: string, paymentDueDay: int, isActive: bool, memberCount: int, totalDebt: float, totalCredit: float}>
     */
    public function listApartments(Request $request): AnonymousResourceCollection
    {
        return ApartmentResource::collection($this->repository->listApartments($request->attributes->get('actorId'), $request->all()));
    }

    /**
     * Returns apartment details and expense settings.
     * @response array{id: string, name: string, address?: string, heatingType: string, whatsAppNumber?: string, paymentDueDay: int, isActive: bool, createdAt: string, memberCount: int, totalDebt: float, expenseSettings: array<int, array{expenseType: string, defaultAmount: float, chargeTenant: bool, isActive: bool}>}
     */
    public function getApartment(Request $request, string $apartmentId): ApartmentResource
    {
        return new ApartmentResource($this->repository->getApartment($request->attributes->get('actorId'), ['apartmentId' => $apartmentId]));
    }

    /**
     * Updates general apartment settings.
     * @response array{id: string, name: string, heatingType: string, whatsAppNumber?: string, paymentDueDay: int, isActive: bool, fuelAmountReset: bool}
     */
    public function updateApartment(UpdateApartmentRequest $request, string $apartmentId): ApartmentResource
    {
        return new ApartmentResource($this->repository->updateApartment($request->attributes->get('actorId'), ['apartmentId' => $apartmentId] + $request->validated()));
    }

    /**
     * Returns monthly apartment expense settings.
     * @response array{apartmentId: string, heatingType: string, items: array<int, array{expenseType: string, defaultAmount: float, chargeTenant: bool, isActive: bool, updatedAt: string}>}
     */
    public function getExpenseSettings(Request $request, string $apartmentId): ExpenseSettingsResource
    {
        return new ExpenseSettingsResource($this->repository->getExpenseSettings($request->attributes->get('actorId'), ['apartmentId' => $apartmentId]));
    }

    /**
     * Partially updates monthly expense settings.
     * @response array{apartmentId: string, heatingType: string, items: array<int, array{expenseType: string, defaultAmount: float, chargeTenant: bool, isActive: bool, updatedAt: string}>}
     */
    public function updateExpenseSettings(UpdateExpenseSettingsRequest $request, string $apartmentId): ExpenseSettingsResource
    {
        return new ExpenseSettingsResource($this->repository->updateExpenseSettings($request->attributes->get('actorId'), ['apartmentId' => $apartmentId] + $request->validated()));
    }
}
