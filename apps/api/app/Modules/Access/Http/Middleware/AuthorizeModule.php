<?php

namespace App\Modules\Access\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeModule
{
    private const ACTIONS = ['GET' => 'view', 'HEAD' => 'view', 'POST' => 'create', 'PUT' => 'update', 'PATCH' => 'update', 'DELETE' => 'delete'];

    public function handle(Request $request, Closure $next, string $module): Response
    {
        Gate::authorize($module.'.'.self::ACTIONS[$request->method()]);

        return $next($request);
    }
}
