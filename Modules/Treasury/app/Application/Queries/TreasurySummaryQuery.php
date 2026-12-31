<?php

declare(strict_types=1);

namespace Modules\Treasury\Application\Queries;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CashMovement;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryAccount;

final class TreasurySummaryQuery
{
    /**
     * Devuelve el resumen de flujo del mes/período indicado y el saldo total derivado.
     *
     * @return array{income: float, expense: float, net: float, total_balance: float}
     */
    public function periodSummary(int $companyId, string $periodMonth): array
    {
        $start = Carbon::createFromFormat('Y-m', $periodMonth)->startOfMonth()->toDateString();
        $end = Carbon::createFromFormat('Y-m', $periodMonth)->endOfMonth()->toDateString();

        $totals = CashMovement::withoutCompanyScope()
            ->where('company_id', $companyId)
            ->where('status', 'posted')
            ->whereBetween('movement_date', [$start, $end])
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS total_expense
            ")
            ->first();

        $income = (float) ($totals?->total_income ?? 0);
        $expense = (float) ($totals?->total_expense ?? 0);

        return [
            'income' => $income,
            'expense' => $expense,
            'net' => $income - $expense,
            'total_balance' => $this->totalBalance($companyId),
        ];
    }

    public function totalBalance(int $companyId): float
    {
        $opening = (float) TreasuryAccount::withoutCompanyScope()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->sum('opening_balance');

        $net = CashMovement::withoutCompanyScope()
            ->join('treasury_accounts', 'treasury_accounts.id', '=', 'treasury_movements.account_id')
            ->where('treasury_movements.company_id', $companyId)
            ->where('treasury_movements.status', 'posted')
            ->where('treasury_accounts.is_active', true)
            ->whereNull('treasury_accounts.deleted_at')
            ->selectRaw("COALESCE(SUM(CASE WHEN treasury_movements.type = 'income' THEN treasury_movements.amount ELSE -treasury_movements.amount END), 0) AS net_amount")
            ->value('net_amount');

        return $opening + (float) ($net ?? 0);
    }

    /**
     * Devuelve todas las cuentas de la empresa con su saldo actual derivado (sin N+1).
     *
     * @return Collection<int, TreasuryAccount>
     */
    public function accountsWithBalances(int $companyId): Collection
    {
        $accounts = TreasuryAccount::withoutCompanyScope()
            ->with('currency:id,code,symbol')
            ->where('company_id', $companyId)
            ->orderByDesc('is_default')
            ->orderBy('code')
            ->get();

        $aggregates = CashMovement::withoutCompanyScope()
            ->where('company_id', $companyId)
            ->where('status', 'posted')
            ->groupBy('account_id')
            ->selectRaw("
                account_id,
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS total_expense
            ")
            ->get()
            ->keyBy('account_id');

        foreach ($accounts as $account) {
            $agg = $aggregates->get($account->id);
            $income = (float) ($agg?->total_income ?? 0);
            $expense = (float) ($agg?->total_expense ?? 0);
            $account->setAttribute('total_income', $income);
            $account->setAttribute('total_expense', $expense);
            $account->setAttribute('current_balance', (float) $account->opening_balance + $income - $expense);
        }

        return $accounts;
    }
}
