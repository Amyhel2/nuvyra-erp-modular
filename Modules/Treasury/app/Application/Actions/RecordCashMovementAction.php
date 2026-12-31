<?php

declare(strict_types=1);

namespace Modules\Treasury\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CashMovement;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryAccount;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryCategory;

final class RecordCashMovementAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function execute(
        User $actor,
        Company $company,
        array $data,
        ?string $sourceType = null,
        ?int $sourceId = null,
    ): CashMovement {
        return DB::transaction(function () use ($actor, $company, $data, $sourceType, $sourceId): CashMovement {
            $type = (string) $data['type'];
            $amount = (float) $data['amount'];

            if (! in_array($type, ['income', 'expense'], true)) {
                throw ValidationException::withMessages([
                    'type' => 'El tipo de movimiento debe ser ingreso o egreso.',
                ]);
            }

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'El monto debe ser mayor a cero.',
                ]);
            }

            $account = TreasuryAccount::withoutCompanyScope()
                ->where('company_id', $company->id)
                ->where('is_active', true)
                ->find((int) $data['account_id']);

            if ($account === null) {
                throw ValidationException::withMessages([
                    'account_id' => 'La cuenta seleccionada no existe o está inactiva.',
                ]);
            }

            $category = TreasuryCategory::withoutCompanyScope()
                ->where('company_id', $company->id)
                ->where('is_active', true)
                ->find((int) $data['category_id']);

            if ($category === null || $category->type !== $type) {
                throw ValidationException::withMessages([
                    'category_id' => 'La categoría seleccionada no es válida para este tipo de movimiento.',
                ]);
            }

            $movement = CashMovement::withoutCompanyScope()->create([
                'company_id' => $company->id,
                'account_id' => $account->id,
                'category_id' => $category->id,
                'branch_id' => $data['branch_id'] ?? $actor->default_branch_id,
                'type' => $type,
                'movement_date' => $data['movement_date'],
                'amount' => $amount,
                'payment_method' => (string) ($data['payment_method'] ?? 'cash'),
                'reference' => ! empty($data['reference']) ? trim((string) $data['reference']) : null,
                'description' => trim((string) $data['description']),
                'status' => 'posted',
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->auditLogger->record(
                moduleCode: 'treasury',
                action: 'created',
                auditable: $movement,
                newValues: [
                    'type' => $movement->type,
                    'account' => $account->code,
                    'category' => $category->code,
                    'amount' => (float) $movement->amount,
                    'movement_date' => $movement->movement_date?->toDateString(),
                    'description' => $movement->description,
                ],
                companyId: $company->id,
                userId: $actor->id,
            );

            return $movement->fresh(['account', 'category']);
        });
    }
}
