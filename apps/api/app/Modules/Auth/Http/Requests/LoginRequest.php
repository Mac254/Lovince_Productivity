<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Users\Enums\AccountStatus;
use App\Modules\Users\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    private const MAX_ATTEMPTS = 5;

    private const MAX_ACCOUNT_ATTEMPTS = 20;

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $credentials = $this->only('email', 'password');

        $status = null;
        $active = function (User $user) use (&$status) {
            $status = $user->status;

            return $status === AccountStatus::Active;
        };

        if (! Auth::guard('web')->attemptWhen($credentials, $active, $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey(), 60);
            RateLimiter::hit($this->accountKey(), 3600);

            throw ValidationException::withMessages([
                'email' => match ($status) {
                    AccountStatus::Pending => 'Your account is waiting for an administrator to approve it.',
                    AccountStatus::Suspended => 'Your account is suspended. Contact an administrator.',
                    default => __('auth.failed'),
                },
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        RateLimiter::clear($this->accountKey());
    }

    private function ensureIsNotRateLimited(): void
    {
        $key = match (true) {
            RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS) => $this->throttleKey(),
            RateLimiter::tooManyAttempts($this->accountKey(), self::MAX_ACCOUNT_ATTEMPTS) => $this->accountKey(),
            default => null,
        };

        if ($key === null) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($key);

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ])->status(429);
    }

    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }

    private function accountKey(): string
    {
        return 'login-account:'.hash('sha256', Str::lower(trim((string) $this->string('email'))));
    }
}
