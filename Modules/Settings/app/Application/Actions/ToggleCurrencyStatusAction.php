<?php

declare(strict_types=1);

namespace Modules\Settings\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;

final class ToggleCurrencyStatusAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function execute(User $actor, Currency $currency, ?int $companyId = null): Currency
    {
        if ($currency->is_active && $currency->is_base) {
            throw ValidationException::withMessages([
                'currency' => 'No puedes desactivar la moneda base del sistema.',
            ]);
        }

        if ($currency->is_active) {
            $usedByActiveCompany = Company::query()
                ->where('status', 'active')
                ->where('base_currency_id', $currency->id)
                ->exists();

            if ($usedByActiveCompany) {
                throw ValidationException::withMessages([
                    'currency' => 'No puedes desactivar esta moneda porque está configurada como moneda base en una empresa activa.',
                ]);
            }
        }

        $oldStatus = (bool) $currency->is_active;
        $currency->is_active = ! $oldStatus;
        $currency->save();

        $this->auditLogger->record(
            moduleCode: 'settings',
            action: 'status_changed',
            auditable: $currency,
            oldValues: ['code' => $currency->code, 'is_active' => $oldStatus],
            newValues: ['code' => $currency->code, 'is_active' => (bool) $currency->is_active],
            companyId: $companyId,
            userId: $actor->id,
        );

        return $currency;
    }
}
