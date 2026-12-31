<?php

declare(strict_types=1);

namespace Modules\AccessControl\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class DeleteRoleAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function execute(User $actor, Company $company, Role $role): void
    {
        if ((int) $role->company_id !== $company->id) {
            throw ValidationException::withMessages([
                'role' => 'El rol seleccionado no pertenece a la empresa activa.',
            ]);
        }

        if ($role->is_system) {
            throw ValidationException::withMessages([
                'role' => 'Los roles base del sistema no pueden eliminarse.',
            ]);
        }

        $pivotTable = config('permission.table_names.model_has_roles', 'model_has_roles');
        $teamKey = config('permission.column_names.team_foreign_key', 'company_id');

        $hasAssignedUsers = DB::table($pivotTable)
            ->where('role_id', $role->id)
            ->where($teamKey, $company->id)
            ->exists();

        if ($hasAssignedUsers) {
            throw ValidationException::withMessages([
                'role' => 'No puedes eliminar este rol porque tiene usuarios asignados. Reasigna esos usuarios primero.',
            ]);
        }

        $snapshot = [
            'name' => $role->name,
            'display_name' => $role->display_name,
        ];
        $roleId = $role->id;

        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->auditLogger->record(
            moduleCode: 'access_control',
            action: 'deleted',
            oldValues: $snapshot,
            newValues: ['deleted_role_id' => $roleId],
            companyId: $company->id,
            userId: $actor->id,
        );
    }
}
