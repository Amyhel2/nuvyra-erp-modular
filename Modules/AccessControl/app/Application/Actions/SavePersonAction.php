<?php

declare(strict_types=1);

namespace Modules\AccessControl\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\AccessControl\Infrastructure\Persistence\Eloquent\Models\Person;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;

final class SavePersonAction
{
    private const AUDIT_FIELDS = [
        'first_name',
        'last_name',
        'document_type',
        'document_number',
        'document_extension',
        'email',
        'phone',
        'mobile',
        'address',
        'birth_date',
        'is_active',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, Company $company, array $data, ?Person $person = null): Person
    {
        return DB::transaction(function () use ($actor, $company, $data, $person): Person {
            $payload = Arr::only($data, self::AUDIT_FIELDS);
            $payload['is_active'] = (bool) ($payload['is_active'] ?? true);
            $payload['birth_date'] = ! empty($payload['birth_date']) ? $payload['birth_date'] : null;

            if ($person !== null) {
                $oldValues = Arr::only($person->getAttributes(), self::AUDIT_FIELDS);
                $person->fill($payload);
                $person->updated_by = $actor->id;
                $person->save();

                $this->auditLogger->record(
                    moduleCode: 'access_control',
                    action: 'updated',
                    auditable: $person,
                    oldValues: $oldValues,
                    newValues: Arr::only($person->getAttributes(), self::AUDIT_FIELDS),
                    companyId: $company->id,
                    userId: $actor->id,
                );

                return $person->fresh();
            }

            $person = Person::withoutCompanyScope()->create(array_merge(
                $payload,
                [
                    'company_id' => $company->id,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ],
            ));

            $this->auditLogger->record(
                moduleCode: 'access_control',
                action: 'created',
                auditable: $person,
                newValues: Arr::only($person->getAttributes(), self::AUDIT_FIELDS),
                companyId: $company->id,
                userId: $actor->id,
            );

            return $person->fresh();
        });
    }
}
