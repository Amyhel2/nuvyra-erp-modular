<?php

declare(strict_types=1);

namespace Modules\Treasury\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Partner;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CapitalCommitment;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CapitalContribution;

final class SaveCapitalCommitmentAction
{
    private const AUDIT_FIELDS = [
        'partner_id',
        'currency_id',
        'title',
        'target_amount',
        'installment_amount',
        'frequency',
        'start_date',
        'due_date',
        'status',
        'notes',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function execute(User $actor, Company $company, array $data, ?CapitalCommitment $commitment = null): CapitalCommitment
    {
        return DB::transaction(function () use ($actor, $company, $data, $commitment): CapitalCommitment {
            $partnerExists = Partner::withoutCompanyScope()
                ->where('company_id', $company->id)
                ->where('id', (int) $data['partner_id'])
                ->exists();

            if (! $partnerExists) {
                throw ValidationException::withMessages([
                    'partner_id' => 'El socio seleccionado no pertenece a la empresa activa.',
                ]);
            }

            $payload = Arr::only($data, self::AUDIT_FIELDS);
            $payload['installment_amount'] = ($payload['installment_amount'] !== '' && $payload['installment_amount'] !== null)
                ? $payload['installment_amount']
                : null;
            $payload['due_date'] = ! empty($payload['due_date']) ? $payload['due_date'] : null;

            if ($commitment !== null) {
                $oldValues = Arr::only($commitment->getAttributes(), self::AUDIT_FIELDS);
                $commitment->fill($payload);

                $paidTotal = (float) CapitalContribution::withoutCompanyScope()
                    ->where('commitment_id', $commitment->id)
                    ->where('status', 'posted')
                    ->sum('amount');

                if ($commitment->status !== 'cancelled') {
                    $commitment->status = $paidTotal >= (float) $commitment->target_amount ? 'completed' : 'active';
                }

                $commitment->updated_by = $actor->id;
                $commitment->save();

                $this->auditLogger->record(
                    moduleCode: 'treasury',
                    action: 'updated',
                    auditable: $commitment,
                    oldValues: $oldValues,
                    newValues: Arr::only($commitment->getAttributes(), self::AUDIT_FIELDS),
                    companyId: $company->id,
                    userId: $actor->id,
                );

                return $commitment->fresh(['partner.person', 'currency']);
            }

            $payload['status'] = 'active';
            $commitment = CapitalCommitment::withoutCompanyScope()->create(array_merge(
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
                auditable: $commitment,
                newValues: Arr::only($commitment->getAttributes(), self::AUDIT_FIELDS),
                companyId: $company->id,
                userId: $actor->id,
            );

            return $commitment->fresh(['partner.person', 'currency']);
        });
    }
}
