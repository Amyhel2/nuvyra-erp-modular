<?php

declare(strict_types=1);

namespace Modules\AccessControl\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Modules\AccessControl\Infrastructure\Persistence\Eloquent\Models\Person;

final class TogglePersonStatusAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function execute(User $actor, Person $person): Person
    {
        $oldStatus = (bool) $person->is_active;
        $person->is_active = ! $oldStatus;
        $person->updated_by = $actor->id;
        $person->save();

        $this->auditLogger->record(
            moduleCode: 'access_control',
            action: 'status_changed',
            auditable: $person,
            oldValues: ['is_active' => $oldStatus],
            newValues: ['is_active' => (bool) $person->is_active],
            companyId: $person->company_id,
            userId: $actor->id,
        );

        return $person;
    }
}
