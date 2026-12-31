<?php

declare(strict_types=1);

namespace App\Core\Modules\Middleware;

use App\Core\Modules\ModuleAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureModuleEnabled
{
    public function __construct(
        private readonly ModuleAccessService $moduleAccess,
    ) {}

    public function handle(Request $request, Closure $next, string $moduleCode): Response
    {
        if (! $this->moduleAccess->isEnabled($moduleCode)) {
            abort(403, "El módulo '{$moduleCode}' no está habilitado para la empresa activa.");
        }

        return $next($request);
    }
}
