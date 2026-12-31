<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Organization\Application\Actions\SwitchActiveCompanyAction;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;

new #[Layout('layouts::app')] #[Title('Empresas')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public ?string $feedbackMessage = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    #[On('company-saved')]
    public function handleCompanySaved(string $message): void
    {
        $this->feedbackMessage = $message;
        unset($this->companies);
    }

    public function switchToCompany(int $companyId, SwitchActiveCompanyAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null, 403);

        $action->execute($user, $companyId);

        $this->redirect(route('organization.companies.index'), navigate: false);
    }

    #[Computed]
    public function companies(): LengthAwarePaginator
    {
        $user = auth()->user();

        $query = Company::query()
            ->with(['baseCurrency:id,code,symbol', 'plan:id,name'])
            ->withCount(['branches' => fn ($q) => $q->withoutGlobalScope('company')]);

        if ($user !== null && ! $user->is_super_admin) {
            $query->whereHas('users', fn ($q) => $q->where('users.id', $user->id)->where('company_user.is_active', true));
        }

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($q) use ($term): void {
                $q->where('code', 'like', $term)
                    ->orWhere('trade_name', 'like', $term)
                    ->orWhere('legal_name', 'like', $term)
                    ->orWhere('tax_id', 'like', $term);
            });
        }

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        return $query->orderBy('trade_name')->paginate(10);
    }

    #[Computed]
    public function activeCompanyId(): ?int
    {
        return app(CompanyContext::class)->id();
    }
};
?>

<div class="mx-auto max-w-6xl space-y-6">
    <x-ui.page-header
        title="Empresas"
        subtitle="Administra los datos fiscales, moneda base y sucursales de cada empresa registrada."
    >
        <x-slot:actions>
            @can('organization.companies.create')
                <x-ui.button variant="primary" wire:click="$dispatch('open-company-modal')">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 5v14" />
                        <path d="M5 12h14" />
                    </svg>
                    Nueva empresa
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
        {{-- Barra de filtros --}}
        <div class="flex flex-col gap-3 border-b border-border-subtle p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="relative w-full sm:max-w-xs">
                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8" />
                    <path d="m21 21-4.3-4.3" />
                </svg>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Buscar por código, nombre o NIT..."
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated py-2 pl-9 pr-3 text-sm text-ink placeholder:text-ink-muted/65 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                />
            </div>

            <div class="flex items-center gap-2">
                <select
                    wire:model.live="statusFilter"
                    aria-label="Filtrar por estado"
                    class="rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">Todos los estados</option>
                    <option value="active">Activas</option>
                    <option value="trial">En prueba</option>
                    <option value="suspended">Suspendidas</option>
                    <option value="inactive">Inactivas</option>
                </select>
            </div>
        </div>

        {{-- Tabla --}}
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border-subtle bg-canvas/50 text-xs font-semibold uppercase tracking-wider text-ink-muted">
                    <tr>
                        <th scope="col" class="px-5 py-3">Empresa</th>
                        <th scope="col" class="px-5 py-3">Doc. fiscal</th>
                        <th scope="col" class="px-5 py-3">Moneda / Plan</th>
                        <th scope="col" class="px-5 py-3 text-center">Sucursales</th>
                        <th scope="col" class="px-5 py-3">Estado</th>
                        <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @forelse ($this->companies as $company)
                        @php
                            $isCurrent = $this->activeCompanyId === $company->id;
                            [$statusLabel, $statusVariant] = match ($company->status) {
                                'active' => ['Activa', 'success'],
                                'trial' => ['Prueba', 'warning'],
                                'suspended' => ['Suspendida', 'error'],
                                default => ['Inactiva', 'neutral'],
                            };
                        @endphp
                        <tr class="hover:bg-canvas/30">
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-2">
                                    <span class="font-medium text-ink">{{ $company->trade_name }}</span>
                                    @if ($isCurrent)
                                        <x-ui.badge variant="primary">En uso</x-ui.badge>
                                    @endif
                                </div>
                                <div class="mt-0.5 text-xs text-ink-muted">
                                    <span class="font-medium tabular-nums">{{ $company->code }}</span> &middot; {{ $company->legal_name }}
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-ink-muted tabular-nums">
                                @if ($company->tax_id)
                                    <span class="text-xs font-medium text-ink">{{ $company->tax_id_type }}:</span> {{ $company->tax_id }}
                                @else
                                    <span class="text-xs text-ink-muted/75">Sin registrar</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <div class="text-sm text-ink">{{ $company->baseCurrency?->code ?? '—' }} <span class="text-xs text-ink-muted">({{ $company->baseCurrency?->symbol ?? '' }})</span></div>
                                <div class="text-xs text-ink-muted">{{ $company->plan?->name ?? 'Sin plan' }}</div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-center font-medium text-ink tabular-nums">
                                {{ $company->branches_count }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <x-ui.badge :variant="$statusVariant">{{ $statusLabel }}</x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    @if (! $isCurrent && $company->status === 'active')
                                        <x-ui.button variant="secondary" class="!px-2.5 !py-1.5 text-xs" wire:click="switchToCompany({{ $company->id }})">
                                            Usar
                                        </x-ui.button>
                                    @endif
                                    @can('organization.companies.update')
                                        <x-ui.button variant="ghost" class="!px-2.5 !py-1.5 text-xs" wire:click="$dispatch('open-company-modal', { companyId: {{ $company->id }} })">
                                            Editar
                                        </x-ui.button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-ui.empty-state
                                    title="No se encontraron empresas"
                                    description="Ajusta la búsqueda o registra una nueva empresa para empezar."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->companies->hasPages())
            <div class="border-t border-border-subtle px-5 py-3">
                {{ $this->companies->links() }}
            </div>
        @endif
    </section>

    <livewire:organization::companies.form-modal />
</div>
