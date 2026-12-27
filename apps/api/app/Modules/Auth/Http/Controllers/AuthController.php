<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Modules\Access\Services\AccessControl;
use App\Modules\Auth\Http\Requests\LoginRequest;
use App\Modules\Auth\Services\AuthSession;
use App\Modules\Settings\Services\SettingsRegistry;
use App\Modules\Users\Http\Resources\UserResource;
use App\Shared\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        abort_unless($request->hasSession(), 403, 'Sign in through the Focus web app.');

        $request->authenticate();
        $request->session()->regenerate();

        if ($request->boolean('remember')) {
            AuthSession::markRemembered($request);
        }

        return $this->me($request);
    }

    public function me(Request $request): JsonResponse
    {
        return UserResource::make($request->user())
            ->additional(['meta' => [
                'session' => AuthSession::describe($request),
                'access' => [
                    'role' => $request->user()->role?->only(['key', 'name']),
                    'permissions' => app(AccessControl::class)->permissions($request->user()),
                    'must_change_password' => $request->user()->must_change_password,
                ],
                'settings' => app(SettingsRegistry::class)->resolve($request->user()->settings),
            ]])
            ->response();
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
