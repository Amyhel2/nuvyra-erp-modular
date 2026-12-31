<?php

declare(strict_types=1);

namespace Modules\Treasury\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\FinancialObligation;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\ObligationPayment;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryCategory;

final class SaveObligationAction
{
    private const AUDIT_FIELDS = [
        'currency_id',
        'category_id',
        'creditor_name',
        'title',
        'obligation_type',
        'total_amount',
        'installment_amount',
        'due_day',
        'start_date',
        'end_date',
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
    public function execute(User $actor, Company $company, array $data, ?FinancialObligation $obligation = null): FinancialObligation
    {
        return DB::transaction(function () use ($actor, $company, $data, $obligation): FinancialObligation {
            $category = TreasuryCategory::withoutCompanyScope()
                ->where('company_id', $company->id)
                ->where('type', 'expense')
                ->find((int) $data['category_id']);

            if ($category === null) {
                throw ValidationException::withMessages([
                    'category_id' => 'La categoría seleccionada debe ser de tipo egreso y pertenecer a la empresa activa.',
                ]);
            }

            $payload = Arr::only($data, self::AUDIT_FIELDS);
            $payload['total_amount'] = ($payload['total_amount'] !== '' && $payload['total_amount'] !== null)
                ? $payload['total_amount']
                : null;
            $payload['due_day'] = ($payload['due_day'] !== '' && $payload['due_day'] !== null)
                ? (int) $payload['due_day']
                : null;
            $payload['end_date'] = ! empty($payload['end_date']) ? $payload['end_date'] : null;

            if ($obligation !== null) {
                $oldValues = Arr::only($obligation->getAttributes(), self::AUDIT_FIELDS);
                $obligation->fill($payload);

                if ($obligation->total_amount !== null && $obligation->status !== 'paused') {
                    $paidTotal = (float) ObligationPayment::withoutCompanyScope()
                        ->where('obligation_id', $obligation->id)
                        ->where('status', 'posted')
                        ->sum('amount');

                    $obligation->status = $paidTotal >= (float) $obligation->total_amount ? 'paid' : 'active';
                }

                $obligation->updated_by = $actor->id;
                $obligation->save();

                $this->auditLogger->record(
                    moduleCode: 'treasury',
                    action: 'updated',
                    auditable: $obligation,
                    oldValues: $oldValues,
                    newValues: Arr::only($obligation->getAttributes(), self::AUDIT_FIELDS),
                    companyId: $company->id,
                    userId: $actor->id,
                );

                return $obligation->fresh(['currency', 'category']);
            }

            $payload['status'] = (string) ($payload['status'] ?? 'active');
            $obligation = FinancialObligation::withoutCompanyScope()->create(array_merge(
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
                auditable: $obligation,
                newValues: Arr::only($obligation->getAttributes(), self::AUDIT_FIELDS),
                companyId: $company->id,
                userId: $actor->id,
            );

            return $obligation->fresh(['currency', 'category']);
        });
    }
}
