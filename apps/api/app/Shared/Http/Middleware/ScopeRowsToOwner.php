<?php

namespace App\Shared\Http\Middleware;

use App\Shared\Database\OwnerScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ScopeRowsToOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        OwnerScope::actFor($request->user()?->getAuthIdentifier());

        return $next($request);
    }

    public function terminate(): void
    {
        OwnerScope::actFor(null);
    }
}
