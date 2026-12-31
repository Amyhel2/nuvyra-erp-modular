<?php

declare(strict_types=1);

namespace Modules\AccessControl\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AccessControl\Infrastructure\Persistence\Eloquent\Models\Person;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Branch;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class SaveUserAction
{
    /**
     * Campos permitidos para auditoría (NUNCA incluye `password`).
     */
    private const AUDIT_FIELDS = [
        'name',
        'email',
        'person_id',
        'default_branch_id',
        'status',
        'must_change_password',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $roleIds
     *
     * @throws ValidationException
     */
    public function execute(User $actor, Company $company, array $data, array $roleIds = [], ?User $targetUser = null): User
    {
        return DB::transaction(function () use ($actor, $company, $data, $roleIds, $targetUser): User {
            $personId = ! empty($data['person_id']) ? (int) $data['person_id'] : null;
            if ($personId !== null) {
                $belongsToCompany = Person::withoutCompanyScope()
                    ->where('id', $personId)
                    ->where('company_id', $company->id)
                    ->exists();

                if (! $belongsToCompany) {
                    throw ValidationException::withMessages([
                        'person_id' => 'La persona seleccionada no pertenece a la empresa activa.',
                    ]);
                }
            }

            $branchId = ! empty($data['default_branch_id']) ? (int) $data['default_branch_id'] : null;
            if ($branchId !== null) {
                $branchBelongs = Branch::withoutCompanyScope()
                    ->where('id', $branchId)
                    ->where('company_id', $company->id)
                    ->exists();

                if (! $branchBelongs) {
                    throw ValidationException::withMessages([
                        'default_branch_id' => 'La sucursal seleccionada no pertenece a la empresa activa.',
                    ]);
                }
            }

            $normalizedRoleIds = array_values(array_unique(array_map('intval', $roleIds)));
            $roles = collect();
            if ($normalizedRoleIds !== []) {
                $roles = Role::query()
                    ->where('company_id', $company->id)
                    ->where('guard_name', 'web')
                    ->whereIn('id', $normalizedRoleIds)
                    ->get();

                if ($roles->count() !== count($normalizedRoleIds)) {
                    throw ValidationException::withMessages([
                        'selectedRoleIds' => 'Uno o más roles seleccionados no pertenecen a la empresa activa.',
                    ]);
                }
            }

            $payload = [
                'name' => trim((string) $data['name']),
                'email' => Str::lower(trim((string) $data['email'])),
                'person_id' => $personId,
                'default_branch_id' => $branchId,
                'status' => (string) ($data['status'] ?? 'active'),
                'must_change_password' => (bool) ($data['must_change_password'] ?? false),
            ];

            $isCreating = $targetUser === null;
            $oldValues = null;

            if ($isCreating) {
                $password = (string) ($data['password'] ?? '');
                if ($password === '') {
                    throw ValidationException::withMessages([
                        'password' => 'La contraseña es obligatoria al crear un usuario.',
                    ]);
                }

                $targetUser = User::query()->create(array_merge($payload, [
                    'password' => $password,
                    'default_company_id' => $company->id,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]));
            } else {
                $oldValues = Arr::only($targetUser->getAttributes(), self::AUDIT_FIELDS);

                if ($actor->id === $targetUser->id && $payload['status'] !== 'active') {
                    throw ValidationException::withMessages([
                        'status' => 'No puedes desactivar o suspender tu propia cuenta.',
                    ]);
                }

                if ($targetUser->is_super_admin && ! $actor->is_super_admin) {
                    throw ValidationException::withMessages([
                        'status' => 'Solo un SuperAdmin puede modificar a otro SuperAdmin.',
                    ]);
                }

                $targetUser->fill($payload);
                if (! empty($data['password'])) {
                    $targetUser->password = (string) $data['password'];
                }
                $targetUser->updated_by = $actor->id;
                $targetUser->save();
            }

            $company->users()->syncWithoutDetaching([
                $targetUser->id => [
                    'is_default' => $isCreating,
                    'is_active' => true,
                ],
            ]);

            $registrar = app(PermissionRegistrar::class);
            $previousTeamId = $registrar->getPermissionsTeamId();

            try {
                $registrar->setPermissionsTeamId($company->id);
                $registrar->forgetCachedPermissions();
                $targetUser->syncRoles($roles);
            } finally {
                $registrar->setPermissionsTeamId($previousTeamId);
                $registrar->forgetCachedPermissions();
            }

            $newValues = Arr::only($targetUser->getAttributes(), self::AUDIT_FIELDS);
            $newValues['roles'] = $roles->pluck('name')->values()->all();

            $this->auditLogger->record(
                moduleCode: 'access_control',
                action: $isCreating ? 'created' : 'updated',
                auditable: $targetUser,
                oldValues: $oldValues,
                newValues: $newValues,
                companyId: $company->id,
                userId: $actor->id,
            );

            return $targetUser->fresh();
        });
    }
}
