<?php

namespace App\Modules\Access\Http\Middleware;

use App\Modules\Access\Support\Blocks;
use App\Modules\Access\Support\SessionAddress;
use App\Modules\Users\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class BindSessionToAddress
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('protection.bind_session_to_ip') || ! $request->hasSession()) {
            return $next($request);
        }

        $guard = Auth::guard('web');
        $user = $guard->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        $session = $request->session();
        $bound = $session->get(SessionAddress::KEY);
        $current = SessionAddress::of($request);

        if ($bound === null) {
            $session->put(SessionAddress::KEY, $current);

            return $next($request);
        }

        if ($bound === $current) {
            return $next($request);
        }

        Blocks::record($request, Blocks::IP_CHANGED, ['from' => $bound, 'to' => $current], $user);

        $guard->logout();
        $session->invalidate();
        $session->regenerateToken();

        throw new AuthenticationException('Your sign-in moved to another network. Sign in again.');
    }
}
