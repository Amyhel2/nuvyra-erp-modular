<?php

declare(strict_types=1);

namespace App\Core\Auth\Actions;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AuthenticateUserAction
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    /**
     * Autentica al usuario aplicando rate limiting y regeneración de sesión.
     *
     * @throws ValidationException
     */
    public function execute(string $email, string $password, bool $remember, string $ipAddress): void
    {
        $normalizedEmail = Str::lower(trim($email));
        $throttleKey = $this->throttleKey($normalizedEmail, $ipAddress);

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Demasiados intentos fallidos. Intenta nuevamente en {$seconds} segundos.",
            ]);
        }

        if (! Auth::attempt(['email' => $normalizedEmail, 'password' => $password], $remember)) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            throw ValidationException::withMessages([
                'email' => 'Las credenciales ingresadas no son válidas.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        Session::regenerate();
    }

    private function throttleKey(string $normalizedEmail, string $ipAddress): string
    {
        return Str::transliterate($normalizedEmail.'|'.$ipAddress);
    }
}
