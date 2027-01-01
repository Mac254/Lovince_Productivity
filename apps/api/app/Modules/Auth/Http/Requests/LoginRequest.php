<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Users\Enums\AccountStatus;
use App\Modules\Users\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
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
            foreach ($this->failureKeys() as $key => $rule) {
                RateLimiter::hit($key, $rule['seconds']);
            }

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
        $key = collect($this->failureKeys())
            ->search(fn (array $rule, string $key) => RateLimiter::tooManyAttempts($key, $rule['attempts']));

        if ($key === false) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($key);
        $message = __('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]);

        throw new HttpResponseException(response()->json(
            ['message' => $message, 'errors' => ['email' => [$message]]],
            429,
            ['Retry-After' => $seconds],
        ));
    }

    private function failureKeys(): array
    {
        $rules = config('protection.failed_logins');

        return [
            $this->throttleKey() => $rules['per_email_and_ip'],
            'login-ip:'.$this->ip() => $rules['per_ip'],
            $this->accountKey() => $rules['per_account'],
        ];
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
