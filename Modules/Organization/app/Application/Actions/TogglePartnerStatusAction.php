<?php

declare(strict_types=1);

namespace Modules\Organization\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Partner;

final class TogglePartnerStatusAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function execute(User $actor, Partner $partner): Partner
    {
        $oldStatus = (bool) $partner->is_active;
        $partner->is_active = ! $oldStatus;
        $partner->updated_by = $actor->id;
        $partner->save();

        $this->auditLogger->record(
            moduleCode: 'organization',
            action: 'status_changed',
            auditable: $partner,
            oldValues: ['is_active' => $oldStatus],
            newValues: ['is_active' => (bool) $partner->is_active],
            companyId: $partner->company_id,
            userId: $actor->id,
        );

        return $partner;
    }
}
