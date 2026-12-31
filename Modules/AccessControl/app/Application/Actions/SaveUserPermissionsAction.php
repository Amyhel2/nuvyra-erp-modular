<?php

declare(strict_types=1);

namespace Modules\AccessControl\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Core\Auth\UserPermissionOverrideService;
use App\Core\Modules\ModuleAccessService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AccessControl\Infrastructure\Persistence\Eloquent\Models\UserDeniedPermission;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

final class SaveUserPermissionsAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ModuleAccessService $moduleAccess,
        private readonly UserPermissionOverrideService $overrideService,
    ) {}

    /**
     * Aplica excepciones de permisos por usuario (+ extra / − quitar) dentro
     * de la empresa activa, preservando cualquier excepción de módulos inactivos.
     *
     * @param  array<string, 'inherited'|'grant'|'deny'>  $overrides
     *
     * @throws ValidationException
     */
    public function execute(User $actor, Company $company, User $targetUser, array $overrides): void
    {
        if ($targetUser->is_super_admin) {
            throw ValidationException::withMessages([
                'user' => 'Las cuentas SuperAdmin tienen acceso total y no admiten restricciones puntuales.',
            ]);
        }

        if (! $actor->is_super_admin && $actor->id === $targetUser->id) {
            throw ValidationException::withMessages([
                'user' => 'No puedes modificar tus propios permisos personalizados.',
            ]);
        }

        $belongsToCompany = $targetUser->companies()
            ->where('companies.id', $company->id)
            ->exists();

        if (! $belongsToCompany) {
            throw ValidationException::withMessages([
                'user' => 'El usuario seleccionado no pertenece a la empresa activa.',
            ]);
        }

        DB::transaction(function () use ($actor, $company, $targetUser, $overrides): void {
            $enabledModuleCodes = $this->moduleAccess->enabledModuleCodes($company->id);

            $activePermissions = Permission::query()
                ->whereIn('module_code', $enabledModuleCodes)
                ->pluck('id', 'name'); // ['perm.name' => id]

            $activePermissionIds = $activePermissions->values()->all();

            $activeGrants = [];
            $activeDenies = [];

            foreach ($overrides as $permissionName => $state) {
                if (! $activePermissions->has($permissionName)) {
                    continue;
                }

                if ($state === 'grant') {
                    $activeGrants[] = $permissionName;
                } elseif ($state === 'deny') {
                    $activeDenies[] = $permissionName;
                }
            }

            $activeGrants = array_values(array_unique(array_diff($activeGrants, $activeDenies)));
            $activeDenies = array_values(array_unique($activeDenies));

            $registrar = app(PermissionRegistrar::class);
            $previousTeamId = $registrar->getPermissionsTeamId();

            try {
                $registrar->setPermissionsTeamId($company->id);
                $registrar->forgetCachedPermissions();

                $oldDirectGrants = $targetUser->getDirectPermissions()->pluck('name')->values()->all();
                $oldDenies = $this->overrideService->deniedPermissionNames($targetUser->id, $company->id);

                // Preservar permisos directos que el usuario tuviera de módulos actualmente inactivos
                $preservedInactiveGrants = $targetUser->getDirectPermissions()
                    ->whereNotIn('module_code', $enabledModuleCodes)
                    ->pluck('name')
                    ->values()
                    ->all();

                $finalDirectGrants = array_values(array_unique(array_merge(
                    $preservedInactiveGrants,
                    $activeGrants,
                )));

                $targetUser->syncPermissions($finalDirectGrants);

                // Actualizar denegaciones explícitas solo para módulos activos (preservar inactivos)
                if ($activePermissionIds !== []) {
                    UserDeniedPermission::query()
                        ->where('company_id', $company->id)
                        ->where('user_id', $targetUser->id)
                        ->whereIn('permission_id', $activePermissionIds)
                        ->delete();
                }

                $now = now();
                $rowsToInsert = [];
                foreach ($activeDenies as $permissionName) {
                    $rowsToInsert[] = [
                        'company_id' => $company->id,
                        'user_id' => $targetUser->id,
                        'permission_id' => $activePermissions[$permissionName],
                        'created_by' => $actor->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($rowsToInsert !== []) {
                    UserDeniedPermission::query()->insert($rowsToInsert);
                }

                $finalDenies = UserDeniedPermission::query()
                    ->join('permissions', 'permissions.id', '=', 'user_denied_permissions.permission_id')
                    ->where('user_denied_permissions.company_id', $company->id)
                    ->where('user_denied_permissions.user_id', $targetUser->id)
                    ->pluck('permissions.name')
                    ->values()
                    ->all();

                $this->auditLogger->record(
                    moduleCode: 'access_control',
                    action: 'user_permissions_overridden',
                    auditable: $targetUser,
                    oldValues: [
                        'grants' => $oldDirectGrants,
                        'denies' => $oldDenies,
                    ],
                    newValues: [
                        'grants' => $finalDirectGrants,
                        'denies' => $finalDenies,
                    ],
                    companyId: $company->id,
                    userId: $actor->id,
                );
            } finally {
                $registrar->setPermissionsTeamId($previousTeamId);
                $registrar->forgetCachedPermissions();
                $this->overrideService->clearCache($company->id, $targetUser->id);
            }
        });
    }
}
