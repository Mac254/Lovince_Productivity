<?php

namespace App\Modules\Auth\Http\Middleware;

use App\Modules\Users\Enums\AccountStatus;
use App\Modules\Users\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountMayContinue
{
    private const WHILE_CHANGING_PASSWORD = ['api/v1/auth/me', 'api/v1/auth/logout', 'api/v1/profile/password'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        if ($user->status !== AccountStatus::Active) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            throw new AuthenticationException;
        }

        abort_if($user->must_change_password && ! $request->is(self::WHILE_CHANGING_PASSWORD), 403, 'Choose your own password first.');

        return $next($request);
    }
}
