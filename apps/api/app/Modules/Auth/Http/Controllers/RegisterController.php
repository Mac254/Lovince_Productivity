<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Modules\Access\Models\AccessEvent;
use App\Modules\Access\Services\Registration;
use App\Modules\Auth\Http\Requests\RegisterRequest;
use App\Modules\Users\Enums\AccountStatus;
use App\Modules\Users\Models\User;
use App\Shared\Http\Controllers\Controller;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterController extends Controller
{
    public function __construct(private readonly Registration $registration) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => ['mode' => $this->registration->mode()]]);
    }

    public function store(RegisterRequest $request, AuthController $auth): JsonResponse
    {
        abort_unless($request->hasSession(), 403, 'Sign up through the LovinceTracker web app.');
        $mode = $this->registration->mode();
        abort_if($mode === Registration::CLOSED, 403, 'Sign-ups are closed. Ask an administrator for an account.');
        $status = $mode === Registration::OPEN ? AccountStatus::Active : AccountStatus::Pending;

        try {
            $user = DB::transaction(function () use ($request, $status) {
                $user = new User($request->safe()->only(['name', 'email', 'password']));
                $user->forceFill(['status' => $status])->save();
                AccessEvent::record(null, 'user.registered', $user, details: ['status' => $status->value]);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'An account with this email already exists.']);
        }

        if ($status === AccountStatus::Pending) {
            return response()->json(['data' => ['status' => $status->value]], 202);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return $auth->me($request)->setStatusCode(201);
    }
}
