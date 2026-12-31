<?php

declare(strict_types=1);

namespace App\Core\Auth\Actions;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AuthenticateUserAction
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function __construct(
        private readonly CompanyContext $companyContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Autentica al usuario aplicando rate limiting, estado de cuenta,
     * contexto de empresa, regeneración de sesión y auditoría.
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

        /** @var User $user */
        $user = Auth::user();
        $user->refresh();

        if (! $user->isActive()) {
            Auth::guard('web')->logout();
            Session::invalidate();
            Session::regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'Tu cuenta se encuentra inactiva o suspendida. Contacta al administrador.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        Session::regenerate();

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $ipAddress,
        ])->save();

        $this->companyContext->resolveForUser($user);

        $this->auditLogger->record(
            moduleCode: 'access_control',
            action: 'login',
            auditable: $user,
            newValues: ['ip_address' => $ipAddress],
            userId: $user->id,
        );
    }

    private function throttleKey(string $normalizedEmail, string $ipAddress): string
    {
        return Str::transliterate($normalizedEmail.'|'.$ipAddress);
    }
}
