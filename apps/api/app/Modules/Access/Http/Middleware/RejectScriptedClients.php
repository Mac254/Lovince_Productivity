<?php

namespace App\Modules\Access\Http\Middleware;

use App\Modules\Access\Support\Blocks;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RejectScriptedClients
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('protection.block_scripted_clients')) {
            return $next($request);
        }

        $agent = trim((string) $request->userAgent());
        $reason = match (true) {
            $agent === '' => 'no user agent',
            Str::contains(Str::lower($agent), config('protection.scripted_agents', [])) => 'scripted user agent',
            default => null,
        };

        if ($reason === null) {
            return $next($request);
        }

        Blocks::record($request, Blocks::SCRIPTED_CLIENT, ['reason' => $reason, 'agent' => Str::limit($agent, 120)]);

        return response()->json(['message' => 'Sign in through the LovinceTracker web app.'], 403);
    }
}
