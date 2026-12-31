<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Treasury\Application\Queries\TreasurySummaryQuery;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CashMovement;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryAccount;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryCategory;

new #[Layout('layouts::app')] #[Title('Flujo de caja')] class extends Component
{
    use WithPagination;

    public string $periodMonth = '';

    public string $typeFilter = '';

    public string $accountFilter = '';

    public string $categoryFilter = '';

    public string $statusFilter = '';

    public string $search = '';

    public ?string $feedbackMessage = null;

    public function mount(): void
    {
        $this->periodMonth = now()->format('Y-m');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    #[On('movement-saved')]
    public function handleMovementSaved(string $message): void
    {
        $this->feedbackMessage = $message;
        unset($this->summary, $this->movements);
    }

    #[Computed]
    public function activeCompany(): ?Company
    {
        return app(CompanyContext::class)->current()?->loadMissing('baseCurrency:id,code,symbol');
    }

    #[Computed]
    public function summary(): array
    {
        $company = $this->activeCompany;
        if ($company === null || $this->periodMonth === '') {
            return ['income' => 0.0, 'expense' => 0.0, 'net' => 0.0, 'total_balance' => 0.0];
        }

        return app(TreasurySummaryQuery::class)->periodSummary($company->id, $this->periodMonth);
    }

    #[Computed]
    public function accounts(): Collection
    {
        return TreasuryAccount::query()->orderBy('name')->get(['id', 'name', 'code']);
    }

    #[Computed]
    public function categories(): Collection
    {
        return TreasuryCategory::query()->orderBy('type')->orderBy('name')->get(['id', 'name', 'type']);
    }

    #[Computed]
    public function movements(): LengthAwarePaginator
    {
        $query = CashMovement::query()->with([
            'account:id,name,code,currency_id',
            'account.currency:id,symbol',
            'category:id,name,type',
        ]);

        if ($this->periodMonth !== '') {
            $start = Carbon::createFromFormat('Y-m', $this->periodMonth)->startOfMonth()->toDateString();
            $end = Carbon::createFromFormat('Y-m', $this->periodMonth)->endOfMonth()->toDateString();
            $query->whereBetween('movement_date', [$start, $end]);
        }

        if ($this->typeFilter !== '') {
            $query->where('type', $this->typeFilter);
        }

        if ($this->accountFilter !== '') {
            $query->where('account_id', (int) $this->accountFilter);
        }

        if ($this->categoryFilter !== '') {
            $query->where('category_id', (int) $this->categoryFilter);
        }

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($q) use ($term): void {
                $q->where('description', 'like', $term)
                    ->orWhere('reference', 'like', $term);
            });
        }

        return $query->orderByDesc('movement_date')->orderByDesc('id')->paginate(15);
    }
};
?>

<div class="mx-auto max-w-6xl space-y-6">
    @php $symbol = $this->activeCompany?->baseCurrency?->symbol ?? 'Bs'; @endphp

    <x-ui.page-header
        title="Flujo de caja"
        :subtitle="$this->activeCompany ? 'Control mensual de ingresos, egresos y gastos en ' . $this->activeCompany->trade_name . '.' : 'Selecciona una empresa activa.'"
    >
        <x-slot:actions>
            @can('treasury.movements.create')
                <x-ui.button variant="secondary" wire:click="$dispatch('open-movement-modal', { type: 'income' })">
                    + Registrar ingreso
                </x-ui.button>
                <x-ui.button variant="primary" wire:click="$dispatch('open-movement-modal', { type: 'expense' })">
                    − Registrar egreso / gasto
                </x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    @if ($feedbackMessage)
        <x-ui.alert type="success" class="items-center">
            <div class="flex items-center justify-between gap-3">
                <span>{{ $feedbackMessage }}</span>
                <button type="button" wire:click="$set('feedbackMessage', null)" class="text-xs font-medium underline hover:opacity-80">
                    Ocultar
                </button>
            </div>
        </x-ui.alert>
    @endif

    {{-- Resumen financiero del mes --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-border-subtle bg-surface p-4">
            <p class="text-xs font-medium text-ink-muted">Ingresos del mes</p>
            <p class="mt-1.5 text-xl font-semibold text-success tabular-nums">
                + {{ $symbol }} {{ number_format($this->summary['income'], 2) }}
            </p>
        </div>
        <div class="rounded-xl border border-border-subtle bg-surface p-4">
            <p class="text-xs font-medium text-ink-muted">Egresos y gastos del mes</p>
            <p class="mt-1.5 text-xl font-semibold text-error tabular-nums">
                − {{ $symbol }} {{ number_format($this->summary['expense'], 2) }}
            </p>
        </div>
        <div class="rounded-xl border border-border-subtle bg-surface p-4">
            <p class="text-xs font-medium text-ink-muted">Flujo neto del mes</p>
            <p class="mt-1.5 text-xl font-semibold tabular-nums {{ $this->summary['net'] >= 0 ? 'text-ink' : 'text-error' }}">
                {{ $symbol }} {{ number_format($this->summary['net'], 2) }}
            </p>
        </div>
        <div class="rounded-xl border border-border-subtle bg-primary p-4 text-white">
            <p class="text-xs font-medium text-slate-200">Saldo total disponible</p>
            <p class="mt-1.5 text-xl font-semibold tabular-nums">
                {{ $symbol }} {{ number_format($this->summary['total_balance'], 2) }}
            </p>
        </div>
    </div>

    {{-- Listado de movimientos --}}
    <section class="rounded-xl border border-border-subtle bg-surface">
        <div class="grid grid-cols-1 gap-3 border-b border-border-subtle p-4 sm:grid-cols-2 lg:grid-cols-6">
            <input type="month" wire:model.live="periodMonth" aria-label="Mes"
                class="rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />

            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Concepto o ref..."
                class="rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink placeholder:text-ink-muted/65 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />

            <select wire:model.live="typeFilter" aria-label="Tipo"
                class="rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                <option value="">Ingresos y egresos</option>
                <option value="income">Solo ingresos</option>
                <option value="expense">Solo egresos</option>
            </select>

            <select wire:model.live="accountFilter" aria-label="Cuenta"
                class="rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                <option value="">Todas las cuentas</option>
                @foreach ($this->accounts as $account)
                    <option value="{{ $account->id }}">{{ $account->name }}</option>
                @endforeach
            </select>

            <select wire:model.live="categoryFilter" aria-label="Categoría"
                class="rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                <option value="">Todas las categorías</option>
                @foreach ($this->categories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </select>

            <select wire:model.live="statusFilter" aria-label="Estado"
                class="rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                <option value="">Todos los estados</option>
                <option value="posted">Confirmados</option>
                <option value="voided">Anulados</option>
            </select>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border-subtle bg-canvas/50 text-xs font-semibold uppercase tracking-wider text-ink-muted">
                    <tr>
                        <th scope="col" class="px-5 py-3">Fecha</th>
                        <th scope="col" class="px-5 py-3">Concepto</th>
                        <th scope="col" class="px-5 py-3">Cuenta / Categoría</th>
                        <th scope="col" class="px-5 py-3 text-right">Monto</th>
                        <th scope="col" class="px-5 py-3">Estado</th>
                        <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @forelse ($this->movements as $movement)
                        @php
                            $movSymbol = $movement->account?->currency?->symbol ?? $symbol;
                            $isVoided = $movement->status === 'voided';
                        @endphp
                        <tr class="{{ $isVoided ? 'opacity-60' : 'hover:bg-canvas/30' }}">
                            <td class="whitespace-nowrap px-5 py-3 text-xs text-ink-muted tabular-nums">
                                {{ $movement->movement_date?->format('d/m/Y') }}
                            </td>
                            <td class="px-5 py-3">
                                <div class="font-medium text-ink {{ $isVoided ? 'line-through' : '' }}">{{ $movement->description }}</div>
                                @if ($movement->reference)
                                    <div class="text-xs text-ink-muted">Ref.: {{ $movement->reference }}</div>
                                @endif
                                @if ($isVoided && $movement->void_reason)
                                    <div class="text-xs text-error">Motivo: {{ $movement->void_reason }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-xs">
                                <div class="font-medium text-ink">{{ $movement->account?->name }}</div>
                                <div class="text-ink-muted">{{ $movement->category?->name }}</div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-right font-semibold tabular-nums {{ $isVoided ? 'text-ink-muted line-through' : ($movement->type === 'income' ? 'text-success' : 'text-error') }}">
                                {{ $movement->type === 'income' ? '+' : '−' }} {{ $movSymbol }} {{ number_format((float) $movement->amount, 2) }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3">
                                <x-ui.badge :variant="$isVoided ? 'neutral' : 'success'">
                                    {{ $isVoided ? 'Anulado' : 'Confirmado' }}
                                </x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                @if (! $isVoided)
                                    @can('treasury.movements.void')
                                        <x-ui.button variant="ghost" class="!px-2.5 !py-1.5 text-xs text-error hover:bg-red-50" wire:click="$dispatch('open-void-movement-modal', { movementId: {{ $movement->id }} })">
                                            Anular
                                        </x-ui.button>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-ui.empty-state
                                    title="Sin movimientos en este período"
                                    description="Registra un ingreso, gasto mensual o aporte de socio para ver el flujo aquí."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->movements->hasPages())
            <div class="border-t border-border-subtle px-5 py-3">
                {{ $this->movements->links() }}
            </div>
        @endif
    </section>

    <livewire:treasury::movements.form-modal />
    <livewire:treasury::movements.void-modal />
</div>
