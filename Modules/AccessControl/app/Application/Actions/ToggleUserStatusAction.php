<?php

declare(strict_types=1);

namespace Modules\AccessControl\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;

final class ToggleUserStatusAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function execute(User $actor, Company $company, User $targetUser): User
    {
        if ($actor->id === $targetUser->id) {
            throw ValidationException::withMessages([
                'user' => 'No puedes suspender tu propia cuenta mientras tienes la sesión iniciada.',
            ]);
        }

        if ($targetUser->is_super_admin && ! $actor->is_super_admin) {
            throw ValidationException::withMessages([
                'user' => 'Solo un SuperAdmin puede cambiar el estado de otro SuperAdmin.',
            ]);
        }

        $oldStatus = (string) ($targetUser->status ?? 'active');
        $newStatus = $oldStatus === 'active' ? 'suspended' : 'active';

        $targetUser->status = $newStatus;
        $targetUser->updated_by = $actor->id;
        $targetUser->save();

        $this->auditLogger->record(
            moduleCode: 'access_control',
            action: 'status_changed',
            auditable: $targetUser,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => $newStatus],
            companyId: $company->id,
            userId: $actor->id,
        );

        return $targetUser;
    }
}
