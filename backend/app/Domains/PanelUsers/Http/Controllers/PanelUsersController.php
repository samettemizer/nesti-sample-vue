<?php

namespace App\Domains\PanelUsers\Http\Controllers;

use App\Domains\PanelUsers\Http\Requests\CreateUserRequest;
use App\Domains\PanelUsers\Http\Requests\ListUsersRequest;
use App\Domains\PanelUsers\Http\Requests\ResetPasswordRequest;
use App\Domains\PanelUsers\Http\Requests\UpdateUserRequest;
use App\Domains\PanelUsers\Http\Resources\PanelUserPageResource;
use App\Domains\PanelUsers\Http\Resources\PanelUserResource;
use App\Domains\PanelUsers\Http\Resources\RoleResource;
use App\Domains\PanelUsers\RepositoryContract\PanelUsersRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class PanelUsersController
{
    public function __construct(private PanelUsersRepository $repository) {}

    /** @return JsonResponse<array{userId:string,fullName:string,email:string,roles:string[],apartmentIds:string[],createdAt:string}, 201> */
    public function createUser(CreateUserRequest $request): JsonResponse
    {
        $result = $this->repository->createUser($request->attributes->get('actorId'), $request->all());
        return (new PanelUserResource($result))->response()->setStatusCode(201)->header('Location', '/panel-users/'.$result['userId']);
    }

    /** @response array{items:array<array{userId:string,fullName:string,email:string,isActive:bool,createdAt:string,roles:string[],apartments:array<array{apartmentId:string,name:string}>}>,totalCount:int,page:int,pageSize:int,totalPages:int} */
    public function listUsers(ListUsersRequest $request): PanelUserPageResource
    {
        return new PanelUserPageResource($this->repository->listUsers($request->attributes->get('actorId'), $request->all()));
    }

    /** @response array{userId:string,fullName:string,email:string,isActive:bool,roles:string[],apartmentIds:string[],revokedTokenCount:int} */
    public function updateUser(UpdateUserRequest $request, string $userId): PanelUserResource
    {
        return new PanelUserResource($this->repository->updateUser($request->attributes->get('actorId'), array_merge($request->all(), ['userId' => $userId])));
    }

    /** @return array{userId:string,revokedTokenCount:int} */
    public function resetPassword(ResetPasswordRequest $request, string $userId): array
    {
        return $this->repository->resetPassword($request->attributes->get('actorId'), array_merge($request->all(), ['userId' => $userId]));
    }

    /** @return array{userId:string,isActive:bool,revokedTokenCount:int} */
    public function deactivateUser(Request $request, string $userId): array
    {
        return $this->repository->deactivateUser($request->attributes->get('actorId'), ['userId' => $userId]);
    }

    /** @response array<array{name:string,description?:string}> */
    public function listRoles(Request $request): AnonymousResourceCollection
    {
        return RoleResource::collection($this->repository->listRoles($request->attributes->get('actorId'), []));
    }
}
