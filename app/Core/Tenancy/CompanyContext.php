<?php

declare(strict_types=1);

namespace App\Core\Tenancy;

use App\Models\User;
use Illuminate\Support\Facades\Session;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Spatie\Permission\PermissionRegistrar;

final class CompanyContext
{
    private ?Company $current = null;

    public function set(?Company $company): void
    {
        $this->current = $company;

        if (app()->bound(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->setPermissionsTeamId($company?->id);
        }

        if ($company !== null && app()->bound('session.store')) {
            Session::put('active_company_id', $company->id);
        }
    }

    public function current(): ?Company
    {
        return $this->current;
    }

    public function id(): ?int
    {
        return $this->current?->id;
    }

    public function clear(): void
    {
        $this->current = null;

        if (app()->bound(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        }

        if (app()->bound('session.store')) {
            Session::forget('active_company_id');
        }
    }

    public function resolveForUser(User $user): ?Company
    {
        $sessionCompanyId = app()->bound('session.store') ? Session::get('active_company_id') : null;

        if ($sessionCompanyId !== null) {
            $company = $this->findAccessibleCompany($user, (int) $sessionCompanyId);
            if ($company !== null) {
                $this->set($company);

                return $company;
            }
        }

        if ($user->default_company_id !== null) {
            $company = $this->findAccessibleCompany($user, (int) $user->default_company_id);
            if ($company !== null) {
                $this->set($company);

                return $company;
            }
        }

        $fallback = $user->companies()
            ->wherePivot('is_active', true)
            ->where('companies.status', 'active')
            ->orderByDesc('company_user.is_default')
            ->orderBy('companies.id')
            ->first();

        $this->set($fallback);

        return $fallback;
    }

    private function findAccessibleCompany(User $user, int $companyId): ?Company
    {
        if ($user->is_super_admin) {
            return Company::query()
                ->whereKey($companyId)
                ->where('status', 'active')
                ->first();
        }

        return $user->companies()
            ->wherePivot('is_active', true)
            ->where('companies.id', $companyId)
            ->where('companies.status', 'active')
            ->first();
    }
}
