<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CapitalCommitment;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CapitalContribution;

new #[Layout('layouts::app')] #[Title('Aportes de socios')] class extends Component
{
    public string $statusFilter = '';

    public ?string $feedbackMessage = null;

    public bool $showHistory = false;

    public string $historyTitle = '';

    /** @var list<array<string, mixed>> */
    public array $historyItems = [];

    #[On('contribution-saved')]
    public function handleSaved(string $message): void
    {
        $this->feedbackMessage = $message;
        unset($this->commitments);
    }

    public function openHistory(int $commitmentId): void
    {
        $commitment = CapitalCommitment::query()
            ->with(['partner.person', 'currency'])
            ->findOrFail($commitmentId);

        $symbol = $commitment->currency?->symbol ?? 'Bs';
        $this->historyTitle = ($commitment->partner?->person?->full_name ?? '').' — '.$commitment->title;
        $this->historyItems = CapitalContribution::query()
            ->where('commitment_id', $commitment->id)
            ->orderByDesc('contribution_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (CapitalContribution $c) => [
                'date' => $c->contribution_date?->format('d/m/Y'),
                'period' => $c->period_label ?: '—',
                'amount' => $symbol.' '.number_format((float) $c->amount, 2),
                'reference' => $c->reference ?: '—',
                'status' => $c->status,
            ])
            ->all();

        $this->showHistory = true;
    }

    #[Computed]
    public function activeCompany(): ?Company
    {
        return app(CompanyContext::class)->current();
    }

    #[Computed]
    public function commitments(): Collection
    {
        $query = CapitalCommitment::query()
            ->with(['partner.person:id,first_name,last_name', 'currency:id,code,symbol'])
            ->withSum(['contributions as paid_amount' => fn ($q) => $q->where('status', 'posted')], 'amount');

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        return $query->orderByDesc('status')->orderBy('start_date')->get();
    }
};
?>

<div class="mx-auto max-w-6xl space-y-6">
    <x-ui.page-header
        title="Aportes de socios"
        subtitle="Controla cuánto acordó aportar cada socio, sus abonos mensuales, saldo faltante y si ya completó."
    >
        <x-slot:actions>
            @can('treasury.contributions.manage')
                <x-ui.button variant="primary" wire:click="$dispatch('open-commitment-modal')">
                    + Nuevo compromiso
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
        <div class="flex items-center justify-end border-b border-border-subtle p-4">
            <select wire:model.live="statusFilter" aria-label="Filtrar por estado"
                class="rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                <option value="">Todos los estados</option>
                <option value="active">En curso</option>
                <option value="completed">Completados</option>
                <option value="cancelled">Cancelados</option>
            </select>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border-subtle bg-canvas/50 text-xs font-semibold uppercase tracking-wider text-ink-muted">
                    <tr>
                        <th scope="col" class="px-5 py-3">Socio / Concepto</th>
                        <th scope="col" class="px-5 py-3 text-right">Comprometido</th>
                        <th scope="col" class="px-5 py-3 text-right">Aportado</th>
                        <th scope="col" class="px-5 py-3 text-right">Pendiente</th>
                        <th scope="col" class="px-5 py-3">Avance</th>
                        <th scope="col" class="px-5 py-3">Estado</th>
                        <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @forelse ($this->commitments as $commitment)
                        @php
                            $symbol = $commitment->currency?->symbol ?? 'Bs';
                            $target = (float) $commitment->target_amount;
                            $paid = (float) ($commitment->paid_amount ?? 0);
                            $pending = max(0, $target - $paid);
                            $pct = $target > 0 ? min(100, round(($paid / $target) * 100)) : 0;
                            [$statusLabel, $statusVariant] = match ($commitment->status) {
                                'completed' => ['Completado', 'success'],
                                'cancelled' => ['Cancelado', 'neutral'],
                                default => ['En curso', 'primary'],
                            };
                        @endphp
                        <tr class="hover:bg-canvas/30">
                            <td class="px-5 py-3.5">
                                <div class="font-medium text-ink">{{ $commitment->partner?->person?->full_name ?? '—' }}</div>
                                <div class="text-xs text-ink-muted">{{ $commitment->title }}</div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right text-ink tabular-nums">
                                {{ $symbol }} {{ number_format($target, 2) }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right font-medium text-success tabular-nums">
                                {{ $symbol }} {{ number_format($paid, 2) }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right font-medium tabular-nums {{ $pending > 0 ? 'text-ink' : 'text-ink-muted' }}">
                                {{ $symbol }} {{ number_format($pending, 2) }}
                            </td>
                            <td class="w-36 px-5 py-3.5">
                                <div class="flex items-center gap-2">
                                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-border-subtle">
                                        <div class="h-full rounded-full {{ $pct >= 100 ? 'bg-success' : 'bg-primary' }}" style="width: {{ $pct }}%"></div>
                                    </div>
                                    <span class="w-9 text-right text-xs font-medium text-ink-muted tabular-nums">{{ $pct }}%</span>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <x-ui.badge :variant="$statusVariant">{{ $statusLabel }}</x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <x-ui.button variant="ghost" class="!px-2.5 !py-1.5 text-xs" wire:click="openHistory({{ $commitment->id }})">
                                        Historial
                                    </x-ui.button>
                                    @can('treasury.contributions.manage')
                                        @if ($commitment->status === 'active')
                                            <x-ui.button variant="primary" class="!px-2.5 !py-1.5 text-xs" wire:click="$dispatch('open-contribution-payment-modal', { commitmentId: {{ $commitment->id }} })">
                                                Registrar aporte
                                            </x-ui.button>
                                        @endif
                                        <x-ui.button variant="secondary" class="!px-2.5 !py-1.5 text-xs" wire:click="$dispatch('open-commitment-modal', { commitmentId: {{ $commitment->id }} })">
                                            Editar
                                        </x-ui.button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <x-ui.empty-state
                                    title="Sin compromisos de aporte"
                                    description="Registra socios en Organización y luego crea sus compromisos de aporte mensual aquí."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <x-ui.modal name="contribution-history" wire:model="showHistory" maxWidth="lg" title="Historial de aportes" :subtitle="$historyTitle">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-border-subtle text-ink-muted">
                    <tr>
                        <th class="py-2 pr-3">Fecha</th>
                        <th class="py-2 pr-3">Período</th>
                        <th class="py-2 pr-3">Referencia</th>
                        <th class="py-2 pr-3 text-right">Monto</th>
                        <th class="py-2">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @forelse ($historyItems as $item)
                        <tr>
                            <td class="py-2 pr-3 tabular-nums">{{ $item['date'] }}</td>
                            <td class="py-2 pr-3 tabular-nums">{{ $item['period'] }}</td>
                            <td class="py-2 pr-3 text-ink-muted">{{ $item['reference'] }}</td>
                            <td class="py-2 pr-3 text-right font-semibold tabular-nums {{ $item['status'] === 'voided' ? 'line-through text-ink-muted' : 'text-success' }}">{{ $item['amount'] }}</td>
                            <td class="py-2">
                                <x-ui.badge :variant="$item['status'] === 'voided' ? 'neutral' : 'success'">
                                    {{ $item['status'] === 'voided' ? 'Anulado' : 'Confirmado' }}
                                </x-ui.badge>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-ink-muted">Aún no se registraron abonos.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-slot:footer>
            <x-ui.button variant="secondary" @click="open = false">Cerrar</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <livewire:treasury::contributions.commitment-modal />
    <livewire:treasury::contributions.payment-modal />
</div>
