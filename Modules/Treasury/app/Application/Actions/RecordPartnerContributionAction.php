<?php

declare(strict_types=1);

namespace Modules\Treasury\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CapitalCommitment;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CapitalContribution;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryCategory;

final class RecordPartnerContributionAction
{
    public function __construct(
        private readonly RecordCashMovementAction $recordCashMovement,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Registra un aporte de socio y genera automáticamente el ingreso real
     * en Tesorería. Al alcanzar el monto comprometido, marca el compromiso
     * como 'completed'.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function execute(
        User $actor,
        Company $company,
        CapitalCommitment $commitment,
        array $data,
    ): CapitalContribution {
        return DB::transaction(function () use ($actor, $company, $commitment, $data): CapitalContribution {
            if ((int) $commitment->company_id !== $company->id) {
                throw ValidationException::withMessages([
                    'commitment' => 'El compromiso no pertenece a la empresa activa.',
                ]);
            }

            if ($commitment->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'commitment' => 'No puedes registrar aportes en un compromiso cancelado.',
                ]);
            }

            $amount = (float) $data['amount'];
            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'El monto del aporte debe ser mayor a cero.',
                ]);
            }

            $incomeCategory = TreasuryCategory::withoutCompanyScope()
                ->where('company_id', $company->id)
                ->where('type', 'income')
                ->where('is_active', true)
                ->orderByRaw("CASE WHEN code = 'ING-APORTES' THEN 0 ELSE 1 END")
                ->first();

            if ($incomeCategory === null) {
                throw ValidationException::withMessages([
                    'account_id' => 'No existe una categoría de ingreso activa para registrar el aporte.',
                ]);
            }

            $partnerName = $commitment->partner?->person?->full_name ?? "Socio #{$commitment->partner_id}";
            $periodLabel = ! empty($data['period_label']) ? trim((string) $data['period_label']) : null;
            $description = "Aporte de {$partnerName} — {$commitment->title}".($periodLabel ? " ({$periodLabel})" : '');

            $contribution = CapitalContribution::withoutCompanyScope()->create([
                'company_id' => $company->id,
                'commitment_id' => $commitment->id,
                'partner_id' => $commitment->partner_id,
                'contribution_date' => $data['contribution_date'],
                'period_label' => $periodLabel,
                'amount' => $amount,
                'reference' => ! empty($data['reference']) ? trim((string) $data['reference']) : null,
                'notes' => ! empty($data['notes']) ? trim((string) $data['notes']) : null,
                'status' => 'posted',
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $movement = $this->recordCashMovement->execute(
                actor: $actor,
                company: $company,
                data: [
                    'type' => 'income',
                    'account_id' => (int) $data['account_id'],
                    'category_id' => $incomeCategory->id,
                    'movement_date' => $data['contribution_date'],
                    'amount' => $amount,
                    'payment_method' => (string) ($data['payment_method'] ?? 'transfer'),
                    'reference' => $contribution->reference,
                    'description' => $description,
                ],
                sourceType: CapitalContribution::class,
                sourceId: $contribution->id,
            );

            $contribution->forceFill(['movement_id' => $movement->id])->save();

            // Derivar total aportado desde abonos válidos
            $paidTotal = (float) CapitalContribution::withoutCompanyScope()
                ->where('commitment_id', $commitment->id)
                ->where('status', 'posted')
                ->sum('amount');

            if ($paidTotal >= (float) $commitment->target_amount && $commitment->status !== 'completed') {
                $commitment->forceFill([
                    'status' => 'completed',
                    'updated_by' => $actor->id,
                ])->save();
            }

            $this->auditLogger->record(
                moduleCode: 'treasury',
                action: 'contribution_recorded',
                auditable: $contribution,
                newValues: [
                    'commitment_id' => $commitment->id,
                    'partner_id' => $commitment->partner_id,
                    'amount' => $amount,
                    'movement_id' => $movement->id,
                    'commitment_status' => $commitment->fresh()->status,
                ],
                companyId: $company->id,
                userId: $actor->id,
            );

            return $contribution->fresh(['movement', 'commitment']);
        });
    }
}
