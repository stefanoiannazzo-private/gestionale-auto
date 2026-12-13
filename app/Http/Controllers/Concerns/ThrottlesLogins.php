<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

trait ThrottlesLogins
{
    protected int $maxLoginAttempts = 5;

    protected function throttleKey(Request $request, string $scope): string
    {
        return $scope.'|'.Str::lower((string) $request->input('email')).'|'.$request->getHost().'|'.$request->ip();
    }

    protected function ensureNotRateLimited(Request $request, string $scope): void
    {
        $key = $this->throttleKey($request, $scope);

        if (RateLimiter::tooManyAttempts($key, $this->maxLoginAttempts)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'email' => "Troppi tentativi di accesso. Riprova tra {$seconds} secondi.",
            ]);
        }
    }

    protected function failedLogin(Request $request, string $scope): never
    {
        RateLimiter::hit($this->throttleKey($request, $scope), 60);

        throw ValidationException::withMessages([
            'email' => 'Credenziali non valide.',
        ]);
    }

    protected function clearLoginAttempts(Request $request, string $scope): void
    {
        RateLimiter::clear($this->throttleKey($request, $scope));
    }
}
