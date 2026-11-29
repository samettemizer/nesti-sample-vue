<?php

namespace App\Http\Middleware;

use App\Domains\Authentication\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

final class BearerAuthentication
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->bearerToken()) {
            return response('', 401, ['WWW-Authenticate' => 'Bearer']);
        }
        $user = Auth::guard('sanctum')->forgetUser()->user();
        $token = $user?->currentAccessToken();
        if (!$user instanceof User || !$token instanceof PersonalAccessToken || !$token->expires_at || $token->expires_at->isPast()) {
            return response('', 401, ['WWW-Authenticate' => 'Bearer']);
        }
        $roles = [];
        foreach ($token->abilities ?? [] as $ability) {
            if (is_string($ability) && str_starts_with($ability, 'roles:')) {
                $roles[] = substr($ability, 6);
            }
        }
        $request->attributes->set('actorId', $user->Id);
        $request->attributes->set('roles', $roles);
        return $next($request);
    }
}
