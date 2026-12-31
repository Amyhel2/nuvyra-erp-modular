<?php

declare(strict_types=1);

namespace Modules\Settings\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;

final class SaveCurrencyAction
{
    private const AUDIT_FIELDS = [
        'code',
        'name',
        'symbol',
        'decimal_places',
        'thousands_separator',
        'decimal_separator',
        'exchange_rate',
        'is_base',
        'is_active',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data, ?Currency $currency = null, ?int $companyId = null): Currency
    {
        return DB::transaction(function () use ($actor, $data, $currency, $companyId): Currency {
            $payload = Arr::only($data, self::AUDIT_FIELDS);
            $payload['code'] = Str::upper(trim((string) $payload['code']));
            $payload['is_base'] = (bool) ($payload['is_base'] ?? false);
            $payload['is_active'] = (bool) ($payload['is_active'] ?? true);

            if ($payload['is_base']) {
                $payload['exchange_rate'] = 1.000000;
                $payload['is_active'] = true;

                Currency::query()
                    ->when($currency !== null, fn ($q) => $q->where('id', '!=', $currency->id))
                    ->update(['is_base' => false]);
            }

            if ($currency !== null) {
                $oldValues = Arr::only($currency->getAttributes(), self::AUDIT_FIELDS);
                $currency->fill($payload);
                $currency->save();

                $this->auditLogger->record(
                    moduleCode: 'settings',
                    action: 'updated',
                    auditable: $currency,
                    oldValues: $oldValues,
                    newValues: Arr::only($currency->getAttributes(), self::AUDIT_FIELDS),
                    companyId: $companyId,
                    userId: $actor->id,
                );

                return $currency->fresh();
            }

            $currency = Currency::query()->create($payload);

            $this->auditLogger->record(
                moduleCode: 'settings',
                action: 'created',
                auditable: $currency,
                newValues: Arr::only($currency->getAttributes(), self::AUDIT_FIELDS),
                companyId: $companyId,
                userId: $actor->id,
            );

            return $currency->fresh();
        });
    }
}
