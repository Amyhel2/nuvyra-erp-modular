<?php

declare(strict_types=1);

namespace Modules\Treasury\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryCategory;

final class SaveCategoryAction
{
    private const AUDIT_FIELDS = [
        'code',
        'name',
        'type',
        'is_active',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, Company $company, array $data, ?TreasuryCategory $category = null): TreasuryCategory
    {
        return DB::transaction(function () use ($actor, $company, $data, $category): TreasuryCategory {
            $payload = Arr::only($data, self::AUDIT_FIELDS);
            $payload['code'] = mb_strtoupper(trim((string) $payload['code']));
            $payload['is_active'] = (bool) ($payload['is_active'] ?? true);

            if ($category !== null) {
                $oldValues = Arr::only($category->getAttributes(), self::AUDIT_FIELDS);
                if ($category->is_system) {
                    $payload['code'] = $category->code;
                    $payload['type'] = $category->type;
                    $payload['is_active'] = true;
                }

                $category->fill($payload);
                $category->updated_by = $actor->id;
                $category->save();

                $this->auditLogger->record(
                    moduleCode: 'treasury',
                    action: 'updated',
                    auditable: $category,
                    oldValues: $oldValues,
                    newValues: Arr::only($category->getAttributes(), self::AUDIT_FIELDS),
                    companyId: $company->id,
                    userId: $actor->id,
                );

                return $category->fresh();
            }

            $category = TreasuryCategory::withoutCompanyScope()->create(array_merge(
                $payload,
                [
                    'company_id' => $company->id,
                    'is_system' => false,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ],
            ));

            $this->auditLogger->record(
                moduleCode: 'treasury',
                action: 'created',
                auditable: $category,
                newValues: Arr::only($category->getAttributes(), self::AUDIT_FIELDS),
                companyId: $company->id,
                userId: $actor->id,
            );

            return $category->fresh();
        });
    }
}
