<?php

declare(strict_types=1);

namespace Modules\Organization\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Branch;

final class ToggleBranchStatusAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function execute(User $actor, Branch $branch): Branch
    {
        if ($branch->is_main && $branch->is_active) {
            throw ValidationException::withMessages([
                'branch' => 'No puedes desactivar la sucursal principal. Marca otra sucursal como principal primero.',
            ]);
        }

        $oldStatus = (bool) $branch->is_active;
        $branch->is_active = ! $oldStatus;
        $branch->updated_by = $actor->id;
        $branch->save();

        $this->auditLogger->record(
            moduleCode: 'organization',
            action: 'status_changed',
            auditable: $branch,
            oldValues: ['is_active' => $oldStatus],
            newValues: ['is_active' => (bool) $branch->is_active],
            companyId: $branch->company_id,
            userId: $actor->id,
        );

        return $branch;
    }
}
