<?php

declare(strict_types=1);

namespace Modules\Organization\Application\Actions;

use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;

final class SwitchActiveCompanyAction
{
    public function __construct(
        private readonly CompanyContext $companyContext,
    ) {}

    /**
     * @throws AuthorizationException
     */
    public function execute(User $user, int $companyId): Company
    {
        $query = $user->is_super_admin
            ? Company::query()->where('status', 'active')
            : $user->companies()
                ->wherePivot('is_active', true)
                ->where('companies.status', 'active');

        $company = $query->where('companies.id', $companyId)->first();

        if ($company === null) {
            throw new AuthorizationException('No tienes acceso a la empresa seleccionada o no se encuentra activa.');
        }

        $this->companyContext->set($company);

        return $company;
    }
}
