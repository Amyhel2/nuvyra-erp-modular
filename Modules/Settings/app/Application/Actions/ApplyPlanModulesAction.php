<?php

declare(strict_types=1);

namespace Modules\Settings\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Core\Modules\Models\CompanyModule;
use App\Core\Modules\Models\Module;
use App\Core\Modules\Models\Plan;
use App\Core\Modules\ModuleAccessService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Treasury\Application\Services\TreasuryBootstrapService;

final class ApplyPlanModulesAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ModuleAccessService $moduleAccess,
    ) {}

    public function execute(User $actor, Company $company, Plan $plan): Company
    {
        return DB::transaction(function () use ($actor, $company, $plan): Company {
            $oldPlanId = $company->plan_id;
            $company->plan_id = $plan->id;
            $company->updated_by = $actor->id;
            $company->save();

            $planModuleIds = $plan->modules()->pluck('modules.id')->all();
            $allModules = Module::query()->get();

            foreach ($allModules as $module) {
                $shouldBeActive = $module->is_core || in_array($module->id, $planModuleIds, true);

                if ($shouldBeActive) {
                    CompanyModule::query()->updateOrCreate(
                        [
                            'company_id' => $company->id,
                            'module_id' => $module->id,
                        ],
                        [
                            'status' => 'active',
                            'source' => $module->is_core ? 'core' : 'plan',
                            'enabled_at' => now(),
                            'expires_at' => null,
                            'enabled_by' => $actor->id,
                        ],
                    );
                } else {
                    CompanyModule::query()
                        ->where('company_id', $company->id)
                        ->where('module_id', $module->id)
                        ->update(['status' => 'suspended']);
                }
            }

            $this->moduleAccess->clearCache($company->id);

            $treasuryModule = $allModules->firstWhere('code', 'treasury');
            if ($treasuryModule !== null && in_array($treasuryModule->id, $planModuleIds, true)) {
                app(TreasuryBootstrapService::class)->ensureDefaultsForCompany($company, $actor);
            }

            $this->auditLogger->record(
                moduleCode: 'settings',
                action: 'plan_applied',
                auditable: $company,
                oldValues: ['plan_id' => $oldPlanId],
                newValues: ['plan_id' => $plan->id, 'plan_code' => $plan->code],
                companyId: $company->id,
                userId: $actor->id,
            );

            return $company->fresh(['plan']);
        });
    }
}
