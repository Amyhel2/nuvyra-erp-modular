<?php

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\FinancialObligation;

new #[Layout('layouts::app')] #[Title('Obligaciones y pagos')] class extends Component
{
    public string $currentPeriod = '';

    public ?string $feedbackMessage = null;

    public function mount(): void
    {
        $this->currentPeriod = now()->format('Y-m');
    }

    #[On('obligation-saved')]
    public function handleSaved(string $message): void
    {
        $this->feedbackMessage = $message;
        unset($this->obligations);
    }

    #[Computed]
    public function obligations(): Collection
    {
        return FinancialObligation::query()
            ->with(['currency:id,code,symbol', 'category:id,name'])
            ->withSum(['payments as total_paid' => fn ($q) => $q->where('status', 'posted')], 'amount')
            ->withCount(['payments as paid_this_period' => fn ($q) => $q->where('status', 'posted')->where('period_label', $this->currentPeriod)])
            ->orderByDesc('status')
            ->orderBy('due_day')
            ->get();
    }
};
?>

<div class="mx-auto max-w-6xl space-y-6">
    <x-ui.page-header
        title="Obligaciones y pagos"
        subtitle="Controla pagos mensuales al banco, alquileres y gastos fijos con egreso automático en Tesorería."
    >
        <x-slot:actions>
            @can('treasury.obligations.manage')
                <x-ui.button variant="primary" wire:click="$dispatch('open-obligation-modal')">
                    + Nueva obligación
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

    <section class="rounded-xl border border-border-subtle bg-surface">
        <div class="flex items-center justify-between border-b border-border-subtle px-5 py-3.5">
            <h2 class="text-sm font-semibold text-ink">Período evaluado: {{ $currentPeriod }}</h2>
            <input type="month" wire:model.live="currentPeriod" aria-label="Período"
                class="rounded-lg border border-border-strong bg-surface-elevated px-3 py-1.5 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border-subtle bg-canvas/50 text-xs font-semibold uppercase tracking-wider text-ink-muted">
                    <tr>
                        <th scope="col" class="px-5 py-3">Obligación / Acreedor</th>
                        <th scope="col" class="px-5 py-3">Tipo</th>
                        <th scope="col" class="px-5 py-3 text-right">Cuota</th>
                        <th scope="col" class="px-5 py-3 text-right">Pagado acum.</th>
                        <th scope="col" class="px-5 py-3">Mes {{ $currentPeriod }}</th>
                        <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @forelse ($this->obligations as $obligation)
                        @php
                            $symbol = $obligation->currency?->symbol ?? 'Bs';
                            $typeLabel = match ($obligation->obligation_type) {
                                'bank_loan' => 'Préstamo bancario',
                                'recurring_expense' => 'Gasto recurrente',
                                'debt' => 'Deuda',
                                default => 'Otro',
                            };
                        @endphp
                        <tr class="hover:bg-canvas/30">
                            <td class="px-5 py-3.5">
                                <div class="font-medium text-ink">{{ $obligation->title }}</div>
                                <div class="text-xs text-ink-muted">
                                    {{ $obligation->creditor_name }}@if($obligation->due_day) &middot; Vence día {{ $obligation->due_day }}@endif
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-xs text-ink-muted">
                                <div>{{ $typeLabel }}</div>
                                <div>{{ $obligation->category?->name }}</div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right font-medium text-ink tabular-nums">
                                {{ $symbol }} {{ number_format((float) $obligation->installment_amount, 2) }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right text-ink-muted tabular-nums">
                                {{ $symbol }} {{ number_format((float) ($obligation->total_paid ?? 0), 2) }}
                                @if ($obligation->total_amount !== null)
                                    <span class="block text-[11px]">de {{ $symbol }} {{ number_format((float) $obligation->total_amount, 2) }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                @if ($obligation->status === 'paid')
                                    <x-ui.badge variant="success">Liquidada</x-ui.badge>
                                @elseif ($obligation->paid_this_period > 0)
                                    <x-ui.badge variant="success">Pagado este mes</x-ui.badge>
                                @elseif ($obligation->status === 'paused')
                                    <x-ui.badge variant="neutral">Pausada</x-ui.badge>
                                @else
                                    <x-ui.badge variant="warning">Pendiente</x-ui.badge>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                @can('treasury.obligations.manage')
                                    <div class="inline-flex items-center gap-1.5">
                                        @if ($obligation->status === 'active')
                                            <x-ui.button variant="primary" class="!px-2.5 !py-1.5 text-xs" wire:click="$dispatch('open-obligation-payment-modal', { obligationId: {{ $obligation->id }} })">
                                                Registrar pago
                                            </x-ui.button>
                                        @endif
                                        <x-ui.button variant="ghost" class="!px-2.5 !py-1.5 text-xs" wire:click="$dispatch('open-obligation-modal', { obligationId: {{ $obligation->id }} })">
                                            Editar
                                        </x-ui.button>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-ui.empty-state
                                    title="Sin obligaciones registradas"
                                    description="Registra tu préstamo bancario o gastos fijos mensuales para llevar control de pagos."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <livewire:treasury::obligations.form-modal />
    <livewire:treasury::obligations.payment-modal />
</div>
