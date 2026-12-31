<?php

namespace App\Modules\Access\Http\Middleware;

use App\Modules\Access\Models\AccessEvent;
use App\Modules\Users\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RecordUsage
{
    private const UNCOUNTED = ['Auth', 'Settings', 'Users'];

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $user = $request->user();
        $area = Str::match('/^App\\\\Modules\\\\(\w+)\\\\/', (string) $request->route()?->getControllerClass());
        if (! $user instanceof User || ! $user->exists || $area === '' || $response->getStatusCode() >= 400 || in_array($area, self::UNCOUNTED, true)) {
            return;
        }
        if (User::query()->whereKey($user->id)->exists()) {
            AccessEvent::tally($user, $request, $area);
        }
    }
}
