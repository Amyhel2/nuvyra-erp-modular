<?php

declare(strict_types=1);

namespace App\Core\Auth;

use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AccessControl\Infrastructure\Persistence\Eloquent\Models\UserDeniedPermission;

final class UserPermissionOverrideService
{
    private const CACHE_TTL_SECONDS = 300;

    public function __construct(
        private readonly CompanyContext $companyContext,
    ) {}

    /**
     * @return list<string>
     */
    public function deniedPermissionNames(int $userId, ?int $companyId = null): array
    {
        $resolvedCompanyId = $companyId ?? $this->companyContext->id();

        if ($resolvedCompanyId === null) {
            return [];
        }

        return Cache::remember(
            $this->cacheKey($resolvedCompanyId, $userId),
            self::CACHE_TTL_SECONDS,
            function () use ($resolvedCompanyId, $userId): array {
                return UserDeniedPermission::query()
                    ->join('permissions', 'permissions.id', '=', 'user_denied_permissions.permission_id')
                    ->where('user_denied_permissions.company_id', $resolvedCompanyId)
                    ->where('user_denied_permissions.user_id', $userId)
                    ->pluck('permissions.name')
                    ->values()
                    ->all();
            },
        );
    }

    public function isDenied(User $user, string $ability, ?int $companyId = null): bool
    {
        $resolvedCompanyId = $companyId ?? $this->companyContext->id();

        if ($resolvedCompanyId === null) {
            return false;
        }

        return in_array($ability, $this->deniedPermissionNames($user->id, $resolvedCompanyId), true);
    }

    public function clearCache(int $companyId, int $userId): void
    {
        Cache::forget($this->cacheKey($companyId, $userId));
    }

    /**
     * Devuelve en 2 consultas agregadas la cantidad de permisos extra (+grant)
     * y denegados (−deny) por usuario dentro de una empresa (sin N+1).
     *
     * @param  list<int>  $userIds
     * @return array<int, array{grants: int, denies: int}>
     */
    public function overrideCountsForUsers(int $companyId, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $pivotTable = config('permission.table_names.model_has_permissions', 'model_has_permissions');
        $teamKey = config('permission.column_names.team_foreign_key', 'company_id');
        $morphKey = config('permission.column_names.model_morph_key', 'model_id');

        $grants = DB::table($pivotTable)
            ->where($teamKey, $companyId)
            ->where('model_type', User::class)
            ->whereIn($morphKey, $userIds)
            ->groupBy($morphKey)
            ->selectRaw("{$morphKey} as user_id, COUNT(*) as total")
            ->pluck('total', 'user_id');

        $denies = UserDeniedPermission::query()
            ->where('company_id', $companyId)
            ->whereIn('user_id', $userIds)
            ->groupBy('user_id')
            ->selectRaw('user_id, COUNT(*) as total')
            ->pluck('total', 'user_id');

        $result = [];
        foreach ($userIds as $userId) {
            $result[$userId] = [
                'grants' => (int) ($grants[$userId] ?? 0),
                'denies' => (int) ($denies[$userId] ?? 0),
            ];
        }

        return $result;
    }

    private function cacheKey(int $companyId, int $userId): string
    {
        return "company:{$companyId}:user:{$userId}:denied_permissions";
    }
}
