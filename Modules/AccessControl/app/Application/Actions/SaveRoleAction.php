<?php

declare(strict_types=1);

namespace Modules\AccessControl\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Core\Modules\ModuleAccessService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class SaveRoleAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ModuleAccessService $moduleAccess,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $selectedPermissionNames
     */
    public function execute(
        User $actor,
        Company $company,
        array $data,
        array $selectedPermissionNames,
        ?Role $role = null,
    ): Role {
        return DB::transaction(function () use ($actor, $company, $data, $selectedPermissionNames, $role): Role {
            $isCreating = $role === null;
            $enabledModuleCodes = $this->moduleAccess->enabledModuleCodes($company->id);

            $allowedActivePermissions = Permission::query()
                ->whereIn('module_code', $enabledModuleCodes)
                ->pluck('name')
                ->all();

            $filteredSelected = array_values(array_intersect(
                array_unique($selectedPermissionNames),
                $allowedActivePermissions,
            ));

            $registrar = app(PermissionRegistrar::class);
            $previousTeamId = $registrar->getPermissionsTeamId();

            try {
                $registrar->setPermissionsTeamId($company->id);
                $registrar->forgetCachedPermissions();

                $oldPermissions = [];
                $preservedInactivePermissions = [];

                if ($isCreating) {
                    $slug = Str::slug((string) ($data['name'] ?: $data['display_name']), '_');
                    $role = Role::query()->create([
                        'company_id' => $company->id,
                        'name' => $slug,
                        'display_name' => trim((string) $data['display_name']),
                        'description' => ! empty($data['description']) ? trim((string) $data['description']) : null,
                        'guard_name' => 'web',
                        'is_system' => false,
                    ]);
                } else {
                    $oldPermissions = $role->permissions()->pluck('name')->values()->all();

                    // Preservar permisos de módulos actualmente inactivos para no perder configuración
                    $preservedInactivePermissions = $role->permissions()
                        ->whereNotIn('module_code', $enabledModuleCodes)
                        ->pluck('name')
                        ->all();

                    $updates = [
                        'display_name' => trim((string) $data['display_name']),
                        'description' => ! empty($data['description']) ? trim((string) $data['description']) : null,
                    ];

                    if (! $role->is_system && ! empty($data['name'])) {
                        $updates['name'] = Str::slug((string) $data['name'], '_');
                    }

                    $role->fill($updates);
                    $role->save();
                }

                $finalPermissions = array_values(array_unique(array_merge(
                    $preservedInactivePermissions,
                    $filteredSelected,
                )));

                $role->syncPermissions($finalPermissions);

                $this->auditLogger->record(
                    moduleCode: 'access_control',
                    action: $isCreating ? 'created' : 'permission_changed',
                    auditable: $role,
                    oldValues: $isCreating ? null : ['permissions' => $oldPermissions],
                    newValues: [
                        'name' => $role->name,
                        'display_name' => $role->display_name,
                        'permissions' => $finalPermissions,
                    ],
                    companyId: $company->id,
                    userId: $actor->id,
                );

                return $role->fresh(['permissions']);
            } finally {
                $registrar->setPermissionsTeamId($previousTeamId);
                $registrar->forgetCachedPermissions();
            }
        });
    }
}
