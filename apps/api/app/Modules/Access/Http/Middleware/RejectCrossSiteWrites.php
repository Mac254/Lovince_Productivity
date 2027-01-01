<?php

namespace App\Modules\Access\Http\Middleware;

use App\Modules\Access\Support\Blocks;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Symfony\Component\HttpFoundation\Response;

class RejectCrossSiteWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $reason = match (true) {
            $request->headers->get('Sec-Fetch-Site') === 'cross-site' => 'cross-site fetch',
            ! $this->firstParty($request, 'Origin') => 'foreign origin',
            ! $this->firstParty($request, 'Referer') => 'foreign referer',
            default => null,
        };

        if ($reason === null) {
            return $next($request);
        }

        Blocks::record($request, Blocks::CROSS_SITE, ['reason' => $reason]);

        return response()->json(['message' => 'Use LovinceTracker from its own address.'], 403);
    }

    private function firstParty(Request $request, string $header): bool
    {
        $value = $request->headers->get($header);
        if ($value === null || $value === '') {
            return true;
        }

        return EnsureFrontendRequestsAreStateful::fromFrontend(
            Request::create('/', server: ['HTTP_HOST' => $request->getHttpHost(), 'HTTP_'.strtoupper($header) => $value]),
        );
    }
}
