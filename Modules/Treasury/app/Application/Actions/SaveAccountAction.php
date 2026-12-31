<?php

declare(strict_types=1);

namespace Modules\Treasury\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryAccount;

final class SaveAccountAction
{
    private const AUDIT_FIELDS = [
        'currency_id',
        'code',
        'name',
        'account_type',
        'bank_name',
        'account_number',
        'opening_balance',
        'is_default',
        'is_active',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, Company $company, array $data, ?TreasuryAccount $account = null): TreasuryAccount
    {
        return DB::transaction(function () use ($actor, $company, $data, $account): TreasuryAccount {
            $payload = Arr::only($data, self::AUDIT_FIELDS);
            $payload['code'] = mb_strtoupper(trim((string) $payload['code']));
            $payload['is_default'] = (bool) ($payload['is_default'] ?? false);
            $payload['is_active'] = (bool) ($payload['is_active'] ?? true);

            if ($payload['is_default']) {
                $payload['is_active'] = true;
                TreasuryAccount::withoutCompanyScope()
                    ->where('company_id', $company->id)
                    ->when($account !== null, fn ($q) => $q->where('id', '!=', $account->id))
                    ->update(['is_default' => false]);
            }

            if ($account !== null) {
                $oldValues = Arr::only($account->getAttributes(), self::AUDIT_FIELDS);
                $account->fill($payload);
                $account->updated_by = $actor->id;
                $account->save();

                $this->auditLogger->record(
                    moduleCode: 'treasury',
                    action: 'updated',
                    auditable: $account,
                    oldValues: $oldValues,
                    newValues: Arr::only($account->getAttributes(), self::AUDIT_FIELDS),
                    companyId: $company->id,
                    userId: $actor->id,
                );

                return $account->fresh(['currency']);
            }

            $account = TreasuryAccount::withoutCompanyScope()->create(array_merge(
                $payload,
                [
                    'company_id' => $company->id,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ],
            ));

            $this->auditLogger->record(
                moduleCode: 'treasury',
                action: 'created',
                auditable: $account,
                newValues: Arr::only($account->getAttributes(), self::AUDIT_FIELDS),
                companyId: $company->id,
                userId: $actor->id,
            );

            return $account->fresh(['currency']);
        });
    }
}
