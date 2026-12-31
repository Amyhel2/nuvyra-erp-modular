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
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CashMovement;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\FinancialObligation;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\ObligationPayment;

final class VoidCashMovementAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Anula un movimiento de caja de forma trazable. Si proviene de un aporte
     * de socio o pago de obligación, revierte también ese registro y recalcula
     * el estado del compromiso u obligación.
     *
     * @throws ValidationException
     */
    public function execute(User $actor, Company $company, CashMovement $movement, string $reason): CashMovement
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'void_reason' => 'Debes indicar el motivo de la anulación.',
            ]);
        }

        return DB::transaction(function () use ($actor, $company, $movement, $cleanReason): CashMovement {
            if ((int) $movement->company_id !== $company->id) {
                throw ValidationException::withMessages([
                    'movement' => 'El movimiento no pertenece a la empresa activa.',
                ]);
            }

            if ($movement->status === 'voided') {
                throw ValidationException::withMessages([
                    'movement' => 'Este movimiento ya fue anulado.',
                ]);
            }

            $movement->forceFill([
                'status' => 'voided',
                'voided_at' => now(),
                'voided_by' => $actor->id,
                'void_reason' => $cleanReason,
                'updated_by' => $actor->id,
            ])->save();

            // Si está vinculado a un aporte de socio, revertir y recalcular compromiso
            $contribution = CapitalContribution::withoutCompanyScope()
                ->where('company_id', $company->id)
                ->where('movement_id', $movement->id)
                ->where('status', 'posted')
                ->first();

            if ($contribution !== null) {
                $contribution->forceFill([
                    'status' => 'voided',
                    'updated_by' => $actor->id,
                ])->save();

                $commitment = CapitalCommitment::withoutCompanyScope()->find($contribution->commitment_id);
                if ($commitment !== null && $commitment->status === 'completed') {
                    $paidTotal = (float) CapitalContribution::withoutCompanyScope()
                        ->where('commitment_id', $commitment->id)
                        ->where('status', 'posted')
                        ->sum('amount');

                    if ($paidTotal < (float) $commitment->target_amount) {
                        $commitment->forceFill([
                            'status' => 'active',
                            'updated_by' => $actor->id,
                        ])->save();
                    }
                }
            }

            // Si está vinculado a un pago de obligación, revertir y recalcular obligación
            $payment = ObligationPayment::withoutCompanyScope()
                ->where('company_id', $company->id)
                ->where('movement_id', $movement->id)
                ->where('status', 'posted')
                ->first();

            if ($payment !== null) {
                $payment->forceFill([
                    'status' => 'voided',
                    'updated_by' => $actor->id,
                ])->save();

                $obligation = FinancialObligation::withoutCompanyScope()->find($payment->obligation_id);
                if ($obligation !== null && $obligation->status === 'paid' && $obligation->total_amount !== null) {
                    $paidTotal = (float) ObligationPayment::withoutCompanyScope()
                        ->where('obligation_id', $obligation->id)
                        ->where('status', 'posted')
                        ->sum('amount');

                    if ($paidTotal < (float) $obligation->total_amount) {
                        $obligation->forceFill([
                            'status' => 'active',
                            'updated_by' => $actor->id,
                        ])->save();
                    }
                }
            }

            $this->auditLogger->record(
                moduleCode: 'treasury',
                action: 'voided',
                auditable: $movement,
                oldValues: ['status' => 'posted'],
                newValues: [
                    'status' => 'voided',
                    'void_reason' => $cleanReason,
                    'amount' => (float) $movement->amount,
                ],
                companyId: $company->id,
                userId: $actor->id,
            );

            return $movement->fresh();
        });
    }
}
