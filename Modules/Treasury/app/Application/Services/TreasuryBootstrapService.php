<?php

declare(strict_types=1);

namespace Modules\Treasury\Application\Services;

use App\Models\User;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryAccount;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryCategory;

final class TreasuryBootstrapService
{
    public function ensureDefaultsForCompany(Company $company, ?User $actor = null): void
    {
        $categories = [
            ['code' => 'ING-APORTES', 'name' => 'Aportes de socios', 'type' => 'income', 'is_system' => true],
            ['code' => 'ING-OPERATIVOS', 'name' => 'Ingresos operativos / ventas', 'type' => 'income', 'is_system' => false],
            ['code' => 'ING-OTROS', 'name' => 'Otros ingresos', 'type' => 'income', 'is_system' => false],
            ['code' => 'EGR-BANCO', 'name' => 'Cuota bancaria / préstamo', 'type' => 'expense', 'is_system' => true],
            ['code' => 'EGR-ALQUILER', 'name' => 'Alquiler', 'type' => 'expense', 'is_system' => false],
            ['code' => 'EGR-SERVICIOS', 'name' => 'Servicios básicos', 'type' => 'expense', 'is_system' => false],
            ['code' => 'EGR-OPERATIVOS', 'name' => 'Gastos operativos', 'type' => 'expense', 'is_system' => false],
            ['code' => 'EGR-OTROS', 'name' => 'Otros egresos', 'type' => 'expense', 'is_system' => false],
        ];

        foreach ($categories as $category) {
            TreasuryCategory::withoutCompanyScope()->firstOrCreate(
                [
                    'company_id' => $company->id,
                    'code' => $category['code'],
                ],
                [
                    'name' => $category['name'],
                    'type' => $category['type'],
                    'is_system' => $category['is_system'],
                    'is_active' => true,
                    'created_by' => $actor?->id,
                    'updated_by' => $actor?->id,
                ],
            );
        }

        $hasAccounts = TreasuryAccount::withoutCompanyScope()
            ->where('company_id', $company->id)
            ->exists();

        if (! $hasAccounts) {
            $currencyId = $company->base_currency_id
                ?? Currency::query()->where('is_base', true)->value('id')
                ?? Currency::query()->value('id');

            if ($currencyId !== null) {
                TreasuryAccount::withoutCompanyScope()->create([
                    'company_id' => $company->id,
                    'currency_id' => $currencyId,
                    'code' => 'CAJA-01',
                    'name' => 'Caja General',
                    'account_type' => 'cash',
                    'opening_balance' => 0,
                    'is_default' => true,
                    'is_active' => true,
                    'created_by' => $actor?->id,
                    'updated_by' => $actor?->id,
                ]);

                TreasuryAccount::withoutCompanyScope()->create([
                    'company_id' => $company->id,
                    'currency_id' => $currencyId,
                    'code' => 'BCO-01',
                    'name' => 'Cuenta Bancaria Principal',
                    'account_type' => 'bank',
                    'opening_balance' => 0,
                    'is_default' => false,
                    'is_active' => true,
                    'created_by' => $actor?->id,
                    'updated_by' => $actor?->id,
                ]);
            }
        }
    }
}
