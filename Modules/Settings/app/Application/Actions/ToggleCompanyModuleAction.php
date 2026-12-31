<?php

declare(strict_types=1);

namespace Modules\Settings\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Core\Modules\Models\CompanyModule;
use App\Core\Modules\Models\Module;
use App\Core\Modules\ModuleAccessService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Treasury\Application\Services\TreasuryBootstrapService;

final class ToggleCompanyModuleAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ModuleAccessService $moduleAccess,
    ) {}

    /**
     * @throws ValidationException
     */
    public function execute(User $actor, Company $company, Module $module): CompanyModule
    {
        return DB::transaction(function () use ($actor, $company, $module): CompanyModule {
            $pivot = CompanyModule::query()
                ->where('company_id', $company->id)
                ->where('module_id', $module->id)
                ->first();

            $currentlyActive = $pivot !== null
                && $pivot->status === 'active'
                && ($pivot->expires_at === null || $pivot->expires_at->isFuture());

            if ($currentlyActive && $module->is_core) {
                throw ValidationException::withMessages([
                    'module' => 'Los módulos núcleo del sistema no pueden desactivarse.',
                ]);
            }

            $oldStatus = $pivot?->status ?? 'disabled';
            $newStatus = $currentlyActive ? 'suspended' : 'active';

            $pivot = CompanyModule::query()->updateOrCreate(
                [
                    'company_id' => $company->id,
                    'module_id' => $module->id,
                ],
                [
                    'status' => $newStatus,
                    'source' => $module->is_core ? 'core' : ($pivot?->source === 'plan' ? 'plan' : 'addon'),
                    'enabled_at' => $newStatus === 'active' ? now() : $pivot?->enabled_at,
                    'expires_at' => $newStatus === 'active' ? null : $pivot?->expires_at,
                    'enabled_by' => $actor->id,
                ],
            );

            $this->moduleAccess->clearCache($company->id);

            if ($module->code === 'treasury' && $newStatus === 'active') {
                app(TreasuryBootstrapService::class)->ensureDefaultsForCompany($company, $actor);
            }

            $this->auditLogger->record(
                moduleCode: 'settings',
                action: 'module_toggled',
                auditable: $module,
                oldValues: ['module_code' => $module->code, 'status' => $oldStatus],
                newValues: ['module_code' => $module->code, 'status' => $newStatus],
                companyId: $company->id,
                userId: $actor->id,
            );

            return $pivot;
        });
    }
}
