<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Services\NexoSso\NexoAuthMode;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Login request with per-email+IP rate limiting (ADR-005 §2). Adapted from the
 * Laravel Breeze canonical LoginRequest (nexo-links, CATALOG).
 */
class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /** @throws ValidationException */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        // This tool's own "remember me" is a credential Nexo ID can't revoke:
        // honoured in local mode only (nexo-sso-client, NEXO_AUTH_MODE).
        $remember = $this->boolean('remember') && NexoAuthMode::allowsRemember();

        // Transition: an account already linked to Nexo ID signs in there. The
        // callback only runs once the password matched, so the answer reveals
        // nothing to someone who doesn't know it.
        $linked = false;
        $signedIn = Auth::attemptWhen($this->only('email', 'password'), function (Authenticatable $user) use (&$linked): bool {
            $linked = $user instanceof User && NexoAuthMode::refusesPasswordFor($user->nexo_id_sub);

            return ! $linked;
        }, $remember);

        if ($linked) {
            throw ValidationException::withMessages([
                'email' => __('This account already signs in with Nexo ID.'),
            ]);
        }

        if (! $signedIn) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /** @throws ValidationException */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
