<?php

declare(strict_types=1);

namespace Modules\Organization\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Branch;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;

final class SaveBranchAction
{
    private const AUDIT_FIELDS = [
        'code',
        'name',
        'address',
        'city',
        'phone',
        'email',
        'is_main',
        'is_active',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, Company $company, array $data, ?Branch $branch = null): Branch
    {
        return DB::transaction(function () use ($actor, $company, $data, $branch): Branch {
            $payload = Arr::only($data, self::AUDIT_FIELDS);
            $payload['is_main'] = (bool) ($payload['is_main'] ?? false);
            $payload['is_active'] = (bool) ($payload['is_active'] ?? true);

            if ($payload['is_main']) {
                $payload['is_active'] = true;

                Branch::withoutCompanyScope()
                    ->where('company_id', $company->id)
                    ->when($branch !== null, fn ($q) => $q->where('id', '!=', $branch->id))
                    ->update(['is_main' => false]);
            }

            if ($branch !== null) {
                $oldValues = Arr::only($branch->getAttributes(), self::AUDIT_FIELDS);
                $branch->fill($payload);
                $branch->updated_by = $actor->id;
                $branch->save();

                $this->auditLogger->record(
                    moduleCode: 'organization',
                    action: 'updated',
                    auditable: $branch,
                    oldValues: $oldValues,
                    newValues: Arr::only($branch->getAttributes(), self::AUDIT_FIELDS),
                    companyId: $company->id,
                    userId: $actor->id,
                );

                return $branch->fresh();
            }

            $branch = Branch::withoutCompanyScope()->create(array_merge(
                $payload,
                [
                    'company_id' => $company->id,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ],
            ));

            $this->auditLogger->record(
                moduleCode: 'organization',
                action: 'created',
                auditable: $branch,
                newValues: Arr::only($branch->getAttributes(), self::AUDIT_FIELDS),
                companyId: $company->id,
                userId: $actor->id,
            );

            return $branch->fresh();
        });
    }
}
