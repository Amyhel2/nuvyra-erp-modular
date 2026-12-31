<?php

declare(strict_types=1);

namespace Modules\Organization\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Core\Modules\Models\CompanyModule;
use App\Core\Modules\Models\Module;
use App\Core\Modules\ModuleAccessService;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Branch;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class SaveCompanyAction
{
    private const AUDIT_FIELDS = [
        'code',
        'legal_name',
        'trade_name',
        'tax_id_type',
        'tax_id',
        'legal_nature',
        'economic_activity',
        'email',
        'phone',
        'website',
        'country_code',
        'state_region',
        'city',
        'address',
        'base_currency_id',
        'plan_id',
        'timezone',
        'status',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ModuleAccessService $moduleAccess,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data, ?Company $company = null): Company
    {
        return DB::transaction(function () use ($actor, $data, $company): Company {
            if ($company !== null) {
                $oldValues = Arr::only($company->getAttributes(), self::AUDIT_FIELDS);

                $company->fill(Arr::only($data, self::AUDIT_FIELDS));
                $company->updated_by = $actor->id;
                $company->save();

                $this->auditLogger->record(
                    moduleCode: 'organization',
                    action: 'updated',
                    auditable: $company,
                    oldValues: $oldValues,
                    newValues: Arr::only($company->getAttributes(), self::AUDIT_FIELDS),
                    companyId: $company->id,
                    userId: $actor->id,
                );

                return $company->fresh();
            }

            $company = Company::query()->create(array_merge(
                Arr::only($data, self::AUDIT_FIELDS),
                [
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ],
            ));

            Branch::withoutCompanyScope()->create([
                'company_id' => $company->id,
                'code' => 'SUC-001',
                'name' => 'Casa Matriz',
                'city' => $company->city,
                'address' => $company->address,
                'phone' => $company->phone,
                'email' => $company->email,
                'is_main' => true,
                'is_active' => true,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $coreModules = Module::query()->where('is_core', true)->get();
            foreach ($coreModules as $module) {
                CompanyModule::query()->create([
                    'company_id' => $company->id,
                    'module_id' => $module->id,
                    'status' => 'active',
                    'source' => 'core',
                    'enabled_at' => now(),
                    'enabled_by' => $actor->id,
                ]);
            }
            $this->moduleAccess->clearCache($company->id);

            $company->users()->syncWithoutDetaching([
                $actor->id => ['is_default' => false, 'is_active' => true],
            ]);

            $this->seedCompanyRoles($company, $actor);

            $this->auditLogger->record(
                moduleCode: 'organization',
                action: 'created',
                auditable: $company,
                newValues: Arr::only($company->getAttributes(), self::AUDIT_FIELDS),
                companyId: $company->id,
                userId: $actor->id,
            );

            return $company->fresh();
        });
    }

    private function seedCompanyRoles(Company $company, User $actor): void
    {
        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();

        try {
            $registrar->setPermissionsTeamId($company->id);
            $registrar->forgetCachedPermissions();

            $allPermissions = Permission::query()->pluck('name')->all();

            $definitions = [
                [
                    'name' => 'company_admin',
                    'display_name' => 'Administrador de empresa',
                    'description' => 'Control total de la empresa, usuarios, roles y módulos habilitados.',
                    'permissions' => $allPermissions,
                ],
                [
                    'name' => 'treasurer',
                    'display_name' => 'Tesorero',
                    'description' => 'Gestión de cuentas, movimientos de caja, obligaciones y aportes de socios.',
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
            foreach ($definitions as $definition) {
                $role = Role::query()->updateOrCreate(
                    [
                        'company_id' => $company->id,
                        'name' => $definition['name'],
                        'guard_name' => 'web',
                    ],
                    [
                        'display_name' => $definition['display_name'],
                        'description' => $definition['description'],
                        'is_system' => true,
                    ],
                );

                $existingPermissions = array_values(array_intersect($definition['permissions'], $allPermissions));
                $role->syncPermissions($existingPermissions);

                if ($definition['name'] === 'company_admin') {
                    $adminRole = $role;
                }
            }

            if ($adminRole !== null && ! $actor->hasRole($adminRole)) {
                $actor->assignRole($adminRole);
            }
        } finally {
            $registrar->setPermissionsTeamId($previousTeamId);
            $registrar->forgetCachedPermissions();
        }
    }
}
