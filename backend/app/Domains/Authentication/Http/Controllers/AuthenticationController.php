<?php

namespace App\Domains\Authentication\Http\Controllers;

use App\Domains\Authentication\Http\Requests\ChangePasswordRequest;
use App\Domains\Authentication\Http\Requests\LoginRequest;
use App\Domains\Authentication\Http\Requests\LogoutRequest;
use App\Domains\Authentication\Http\Requests\RefreshTokenRequest;
use App\Domains\Authentication\Http\Resources\CurrentUserResource;
use App\Domains\Authentication\Http\Resources\LoginResource;
use App\Domains\Authentication\Http\Resources\TokenResource;
use App\Domains\Authentication\RepositoryContract\AuthenticationRepository;
use App\Domains\Authentication\RepositoryContract\PasswordRepository;
use Illuminate\Http\Request;

final class AuthenticationController
{
    public function __construct(private AuthenticationRepository $repository) {}

    /** @response array{accessToken:string,accessTokenExpiresAt:string,refreshToken:string,refreshTokenExpiresAt:string,userId:string,fullName:string,email:string,roles:string[],apartments:array<array{id:string,name:string}>} */
    public function login(LoginRequest $request): LoginResource
    {
        return new LoginResource($this->repository->login(array_merge($request->all(), ['_clientIp' => $request->ip()])));
    }

    /** @response array{accessToken:string,accessTokenExpiresAt:string,refreshToken:string,refreshTokenExpiresAt:string} */
    public function refreshToken(RefreshTokenRequest $request): TokenResource
    {
        return new TokenResource($this->repository->refreshToken(array_merge($request->all(), ['_clientIp' => $request->ip()])));
    }

    /** @return array{revokedTokenCount:int} */
    public function logout(LogoutRequest $request): array
    {
        return $this->repository->logout($request->attributes->get('actorId'), $request->all());
    }

    /** @response array{userId:string,fullName:string,email:string,roles:string[],apartments:array<array{id:string,name:string,isActive:bool}>} */
    public function getCurrentUser(Request $request): CurrentUserResource
    {
        return new CurrentUserResource(
            $this->repository->getCurrentUser($request->attributes->get('actorId'), ['_roles' => $request->attributes->get('roles', [])])
        );
    }

    /**
     * Change the signed-in user's own password after verifying the current one.
     *
     * @return array{userId:string}
     */
    public function changePassword(ChangePasswordRequest $request, PasswordRepository $passwords): array
    {
        $userId = (string) $request->attributes->get('actorId');
        $passwords->change($userId, (string) $request->input('newPassword'));

        return ['userId' => $userId];
    }
}
