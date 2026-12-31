<?php

declare(strict_types=1);

namespace App\Core\Modules;

use App\Core\Modules\Models\CompanyModule;
use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Facades\Cache;

final class ModuleAccessService
{
    private const CACHE_TTL_SECONDS = 300;

    public function __construct(
        private readonly CompanyContext $companyContext,
    ) {}

    public function isEnabled(string $moduleCode, ?int $companyId = null): bool
    {
        $resolvedCompanyId = $companyId ?? $this->companyContext->id();

        if ($resolvedCompanyId === null) {
            return false;
        }

        return in_array($moduleCode, $this->enabledModuleCodes($resolvedCompanyId), true);
    }

    /**
     * @return list<string>
     */
    public function enabledModuleCodes(?int $companyId = null): array
    {
        $resolvedCompanyId = $companyId ?? $this->companyContext->id();

        if ($resolvedCompanyId === null) {
            return [];
        }

        return Cache::remember(
            $this->cacheKey($resolvedCompanyId),
            self::CACHE_TTL_SECONDS,
            function () use ($resolvedCompanyId): array {
                return CompanyModule::query()
                    ->join('modules', 'modules.id', '=', 'company_modules.module_id')
                    ->where('company_modules.company_id', $resolvedCompanyId)
                    ->where('company_modules.status', 'active')
                    ->where('modules.is_active', true)
                    ->where(function ($query): void {
                        $query->whereNull('company_modules.expires_at')
                            ->orWhere('company_modules.expires_at', '>', now());
                    })
                    ->orderBy('modules.sort_order')
                    ->pluck('modules.code')
                    ->values()
                    ->all();
            },
        );
    }

    public function clearCache(int $companyId): void
    {
        Cache::forget($this->cacheKey($companyId));
    }

    private function cacheKey(int $companyId): string
    {
        return "company:{$companyId}:enabled_modules";
    }
}
