<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireRoles
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (!array_intersect($roles, $request->attributes->get('roles', []))) {
            return response('', 403);
        }
        return $next($request);
    }
}
