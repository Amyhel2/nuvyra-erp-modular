<?php

declare(strict_types=1);

namespace Modules\Treasury\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\FinancialObligation;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\ObligationPayment;

final class RecordObligationPaymentAction
{
    public function __construct(
        private readonly RecordCashMovementAction $recordCashMovement,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Registra el pago de una obligación (ej. cuota bancaria) y genera
     * automáticamente el egreso correspondiente en Tesorería.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function execute(
        User $actor,
        Company $company,
        FinancialObligation $obligation,
        array $data,
    ): ObligationPayment {
        return DB::transaction(function () use ($actor, $company, $obligation, $data): ObligationPayment {
            if ((int) $obligation->company_id !== $company->id) {
                throw ValidationException::withMessages([
                    'obligation' => 'La obligación no pertenece a la empresa activa.',
                ]);
            }

            $amount = (float) $data['amount'];
            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'El monto del pago debe ser mayor a cero.',
                ]);
            }

            $periodLabel = ! empty($data['period_label']) ? trim((string) $data['period_label']) : null;
            $description = "Pago {$obligation->title} — {$obligation->creditor_name}".($periodLabel ? " ({$periodLabel})" : '');

            $payment = ObligationPayment::withoutCompanyScope()->create([
                'company_id' => $company->id,
                'obligation_id' => $obligation->id,
                'payment_date' => $data['payment_date'],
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
                    'type' => 'expense',
                    'account_id' => (int) $data['account_id'],
                    'category_id' => $obligation->category_id,
                    'movement_date' => $data['payment_date'],
                    'amount' => $amount,
                    'payment_method' => (string) ($data['payment_method'] ?? 'transfer'),
                    'reference' => $payment->reference,
                    'description' => $description,
                ],
                sourceType: ObligationPayment::class,
                sourceId: $payment->id,
            );

            $payment->forceFill(['movement_id' => $movement->id])->save();

            if ($obligation->total_amount !== null) {
                $paidTotal = (float) ObligationPayment::withoutCompanyScope()
                    ->where('obligation_id', $obligation->id)
                    ->where('status', 'posted')
                    ->sum('amount');

                if ($paidTotal >= (float) $obligation->total_amount && $obligation->status !== 'paid') {
                    $obligation->forceFill([
                        'status' => 'paid',
                        'updated_by' => $actor->id,
                    ])->save();
                }
            }

            $this->auditLogger->record(
                moduleCode: 'treasury',
                action: 'obligation_paid',
                auditable: $payment,
                newValues: [
                    'obligation_id' => $obligation->id,
                    'creditor_name' => $obligation->creditor_name,
                    'amount' => $amount,
                    'movement_id' => $movement->id,
                ],
                companyId: $company->id,
                userId: $actor->id,
            );

            return $payment->fresh(['movement', 'obligation']);
        });
    }
}
