<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Modules\Models\CompanyModule;
use App\Core\Modules\Models\Module;
use App\Core\Modules\Models\Plan;
use App\Core\Modules\ModuleAccessService;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Illuminate\Database\Seeder;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Branch;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;
use Modules\Treasury\Application\Services\TreasuryBootstrapService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class InitialCompanySeeder extends Seeder
{
    public function run(): void
    {
        $bobCurrency = Currency::query()->where('code', 'BOB')->first();
        $initialPlan = Plan::query()->where('code', 'inicial')->first();

        $company = Company::query()->updateOrCreate(
            ['code' => 'COMP-001'],
            [
                'legal_name' => 'Nuvyra Empresa Inicial',
                'trade_name' => 'Mi Empresa',
                'tax_id_type' => 'NIT',
                'legal_nature' => 'Emprendimiento',
                'country_code' => 'BO',
                'base_currency_id' => $bobCurrency?->id,
                'plan_id' => $initialPlan?->id,
                'timezone' => 'America/La_Paz',
                'status' => 'active',
            ],
        );

        app(CompanyContext::class)->set($company);

        $mainBranch = Branch::withoutCompanyScope()->updateOrCreate(
            ['company_id' => $company->id, 'code' => 'SUC-001'],
            [
                'name' => 'Casa Matriz',
                'is_main' => true,
                'is_active' => true,
            ],
        );

        $initialModuleCodes = ['organization', 'access_control', 'settings', 'treasury'];
        $initialModules = Module::query()->whereIn('code', $initialModuleCodes)->get();

        foreach ($initialModules as $module) {
            CompanyModule::query()->updateOrCreate(
                ['company_id' => $company->id, 'module_id' => $module->id],
                [
                    'status' => 'active',
                    'source' => $module->is_core ? 'core' : 'plan',
                    'enabled_at' => now(),
                ],
            );
        }

        app(ModuleAccessService::class)->clearCache($company->id);
        app(TreasuryBootstrapService::class)->ensureDefaultsForCompany($company);

        $admin = User::query()->where('email', 'admin@nuvyra.local')->first();
        if ($admin === null) {
            $admin = User::query()->create([
                'name' => 'Administrador Nuvyra',
                'email' => 'admin@nuvyra.local',
                'password' => 'Admin1234!',
                'email_verified_at' => now(),
                'status' => 'active',
                'is_super_admin' => true,
                'default_company_id' => $company->id,
                'default_branch_id' => $mainBranch->id,
            ]);
        } else {
            $admin->forceFill([
                'status' => 'active',
                'is_super_admin' => true,
                'default_company_id' => $admin->default_company_id ?? $company->id,
                'default_branch_id' => $admin->default_branch_id ?? $mainBranch->id,
            ])->save();
        }

        $company->users()->syncWithoutDetaching([
            $admin->id => ['is_default' => true, 'is_active' => true],
        ]);

        // Roles base de la empresa (aislados por company_id mediante Spatie Teams)
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($company->id);
        $registrar->forgetCachedPermissions();

        $allPermissions = Permission::query()->pluck('name')->all();

        $roleDefinitions = [
            [
                'name' => 'company_admin',
                'display_name' => 'Administrador de empresa',
                'description' => 'Control total de la empresa, usuarios, roles y módulos habilitados.',
                'permissions' => $allPermissions,
            ],
            [
                'name' => 'treasurer',
                'display_name' => 'Tesorero',
                'description' => 'Gestión de cuentas, movimientos de caja y aportes de socios.',
                'permissions' => [
                    'organization.partners.view',
                    'treasury.accounts.view',
                    'treasury.accounts.manage',
                    'treasury.categories.manage',
                    'treasury.movements.view',
                    'treasury.movements.create',
                    'treasury.contributions.view',
                    'treasury.contributions.manage',
                    'treasury.obligations.view',
                    'treasury.obligations.manage',
                ],
            ],
            [
                'name' => 'partner_viewer',
                'display_name' => 'Socio / Consulta',
                'description' => 'Acceso de solo lectura a socios, movimientos y estado de aportes.',
                'permissions' => [
                    'organization.partners.view',
                    'treasury.movements.view',
                    'treasury.contributions.view',
                    'treasury.obligations.view',
                ],
            ],
        ];

        $adminRole = null;
        foreach ($roleDefinitions as $roleDef) {
            $role = Role::query()->updateOrCreate(
                [
                    'company_id' => $company->id,
                    'name' => $roleDef['name'],
                    'guard_name' => 'web',
                ],
                [
                    'display_name' => $roleDef['display_name'],
                    'description' => $roleDef['description'],
                    'is_system' => true,
                ],
            );

            $role->syncPermissions($roleDef['permissions']);

            if ($roleDef['name'] === 'company_admin') {
                $adminRole = $role;
            }
        }

        if ($adminRole !== null && ! $admin->hasRole($adminRole)) {
            $admin->assignRole($adminRole);
        }

        app(CompanyContext::class)->clear();
    }
}
