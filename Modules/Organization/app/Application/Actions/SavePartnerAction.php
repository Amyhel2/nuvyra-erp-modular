<?php

declare(strict_types=1);

namespace Modules\Organization\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AccessControl\Infrastructure\Persistence\Eloquent\Models\Person;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Partner;

final class SavePartnerAction
{
    private const AUDIT_FIELDS = [
        'person_id',
        'code',
        'partner_type',
        'ownership_percentage',
        'joined_at',
        'notes',
        'is_active',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function execute(User $actor, Company $company, array $data, ?Partner $partner = null): Partner
    {
        return DB::transaction(function () use ($actor, $company, $data, $partner): Partner {
            $personId = (int) $data['person_id'];
            $belongs = Person::withoutCompanyScope()
                ->where('id', $personId)
                ->where('company_id', $company->id)
                ->exists();

            if (! $belongs) {
                throw ValidationException::withMessages([
                    'person_id' => 'La persona seleccionada no pertenece a la empresa activa.',
                ]);
            }

            $payload = Arr::only($data, self::AUDIT_FIELDS);
            $payload['code'] = mb_strtoupper(trim((string) $payload['code']));
            $payload['ownership_percentage'] = ($payload['ownership_percentage'] !== '' && $payload['ownership_percentage'] !== null)
                ? $payload['ownership_percentage']
                : null;
            $payload['joined_at'] = ! empty($payload['joined_at']) ? $payload['joined_at'] : null;
            $payload['is_active'] = (bool) ($payload['is_active'] ?? true);

            if ($partner !== null) {
                $oldValues = Arr::only($partner->getAttributes(), self::AUDIT_FIELDS);
                $partner->fill($payload);
                $partner->updated_by = $actor->id;
                $partner->save();

                $this->auditLogger->record(
                    moduleCode: 'organization',
                    action: 'updated',
                    auditable: $partner,
                    oldValues: $oldValues,
                    newValues: Arr::only($partner->getAttributes(), self::AUDIT_FIELDS),
                    companyId: $company->id,
                    userId: $actor->id,
                );

                return $partner->fresh(['person']);
            }

            $partner = Partner::withoutCompanyScope()->create(array_merge(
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
                auditable: $partner,
                newValues: Arr::only($partner->getAttributes(), self::AUDIT_FIELDS),
                companyId: $company->id,
                userId: $actor->id,
            );

            return $partner->fresh(['person']);
        });
    }
}
