<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Treasury\Application\Queries\TreasurySummaryQuery;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryCategory;

new #[Layout('layouts::app')] #[Title('Cuentas y categorías')] class extends Component
{
    public ?string $feedbackMessage = null;

    #[On('treasury-config-saved')]
    public function handleSaved(string $message): void
    {
        $this->feedbackMessage = $message;
        unset($this->accounts, $this->categories);
    }

    #[Computed]
    public function activeCompany(): ?Company
    {
        return app(CompanyContext::class)->current();
    }

    #[Computed]
    public function accounts(): Collection
    {
        $company = $this->activeCompany;
        if ($company === null) {
            return collect();
        }

        return app(TreasurySummaryQuery::class)->accountsWithBalances($company->id);
    }

    #[Computed]
    public function categories(): Collection
    {
        return TreasuryCategory::query()->orderBy('type')->orderBy('code')->get();
    }
};
?>

<div class="mx-auto max-w-6xl space-y-6">
    <x-ui.page-header
        title="Cuentas y categorías"
        :subtitle="$this->activeCompany ? 'Cuentas financieras con saldo derivado y categorías de flujo en ' . $this->activeCompany->trade_name . '.' : 'Selecciona una empresa activa.'"
    >
        <x-slot:actions>
            @can('treasury.categories.manage')
                <x-ui.button variant="secondary" wire:click="$dispatch('open-category-modal')">
                    Nueva categoría
                </x-ui.button>
            @endcan
            @can('treasury.accounts.manage')
                <x-ui.button variant="primary" wire:click="$dispatch('open-account-modal')">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 5v14" />
                        <path d="M5 12h14" />
                    </svg>
                    Nueva cuenta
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

    {{-- Cuentas financieras --}}
    <section class="rounded-xl border border-border-subtle bg-surface">
        <div class="border-b border-border-subtle px-5 py-3.5">
            <h2 class="text-sm font-semibold text-ink">Cuentas de caja y banco</h2>
            <p class="text-xs text-ink-muted">Saldo actual calculado desde el saldo inicial + ingresos − egresos confirmados.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border-subtle bg-canvas/50 text-xs font-semibold uppercase tracking-wider text-ink-muted">
                    <tr>
                        <th scope="col" class="px-5 py-3">Cuenta</th>
                        <th scope="col" class="px-5 py-3">Tipo</th>
                        <th scope="col" class="px-5 py-3 text-right">Saldo inicial</th>
                        <th scope="col" class="px-5 py-3 text-right">Saldo actual</th>
                        <th scope="col" class="px-5 py-3">Estado</th>
                        <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @foreach ($this->accounts as $account)
                        @php
                            $typeLabel = match ($account->account_type) {
                                'bank' => 'Banco',
                                'digital_wallet' => 'Billetera digital',
                                default => 'Caja',
                            };
                            $symbol = $account->currency?->symbol ?? 'Bs';
                        @endphp
                        <tr class="hover:bg-canvas/30">
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-2">
                                    <span class="font-medium text-ink">{{ $account->name }}</span>
                                    @if ($account->is_default)
                                        <x-ui.badge variant="primary">Predeterminada</x-ui.badge>
                                    @endif
                                </div>
                                <div class="text-xs text-ink-muted tabular-nums">
                                    {{ $account->code }}@if($account->bank_name) &middot; {{ $account->bank_name }}@endif @if($account->account_number) &middot; {{ $account->account_number }}@endif
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-ink-muted">{{ $typeLabel }}</td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right text-ink-muted tabular-nums">
                                {{ $symbol }} {{ number_format((float) $account->opening_balance, 2) }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right font-semibold tabular-nums {{ $account->current_balance >= 0 ? 'text-ink' : 'text-error' }}">
                                {{ $symbol }} {{ number_format((float) $account->current_balance, 2) }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <x-ui.badge :variant="$account->is_active ? 'success' : 'neutral'">
                                    {{ $account->is_active ? 'Activa' : 'Inactiva' }}
                                </x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                @can('treasury.accounts.manage')
                                    <x-ui.button variant="ghost" class="!px-2.5 !py-1.5 text-xs" wire:click="$dispatch('open-account-modal', { accountId: {{ $account->id }} })">
                                        Editar
                                    </x-ui.button>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- Categorías de flujo --}}
    <section class="rounded-xl border border-border-subtle bg-surface">
        <div class="border-b border-border-subtle px-5 py-3.5">
            <h2 class="text-sm font-semibold text-ink">Categorías de ingresos y egresos</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border-subtle bg-canvas/50 text-xs font-semibold uppercase tracking-wider text-ink-muted">
                    <tr>
                        <th scope="col" class="px-5 py-3">Categoría</th>
                        <th scope="col" class="px-5 py-3">Tipo</th>
                        <th scope="col" class="px-5 py-3">Estado</th>
                        <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @foreach ($this->categories as $category)
                        <tr class="hover:bg-canvas/30">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-2">
                                    <span class="font-medium text-ink">{{ $category->name }}</span>
                                    @if ($category->is_system)
                                        <x-ui.badge variant="neutral">Base</x-ui.badge>
                                    @endif
                                </div>
                                <div class="text-xs text-ink-muted tabular-nums">{{ $category->code }}</div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3">
                                <x-ui.badge :variant="$category->type === 'income' ? 'success' : 'error'">
                                    {{ $category->type === 'income' ? 'Ingreso' : 'Egreso' }}
                                </x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3">
                                <x-ui.badge :variant="$category->is_active ? 'primary' : 'neutral'">
                                    {{ $category->is_active ? 'Activa' : 'Inactiva' }}
                                </x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                @can('treasury.categories.manage')
                                    <x-ui.button variant="ghost" class="!px-2.5 !py-1.5 text-xs" wire:click="$dispatch('open-category-modal', { categoryId: {{ $category->id }} })">
                                        Editar
                                    </x-ui.button>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <livewire:treasury::accounts.account-modal />
    <livewire:treasury::accounts.category-modal />
</div>
