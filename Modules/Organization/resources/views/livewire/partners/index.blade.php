<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Organization\Application\Actions\TogglePartnerStatusAction;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Partner;

new #[Layout('layouts::app')] #[Title('Socios')] class extends Component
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

    #[On('partner-saved')]
    public function handlePartnerSaved(string $message): void
    {
        $this->feedbackMessage = $message;
        unset($this->partners);
    }

    public function toggleStatus(int $partnerId, TogglePartnerStatusAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null || ! $user->can('organization.partners.manage'), 403);

        $partner = Partner::query()->with('person')->findOrFail($partnerId);
        $updated = $action->execute($user, $partner);

        $name = $updated->person?->full_name ?? $updated->code;
        $this->feedbackMessage = $updated->is_active
            ? "Socio \"{$name}\" activado."
            : "Socio \"{$name}\" desactivado.";

        unset($this->partners);
    }

    #[Computed]
    public function activeCompany(): ?Company
    {
        return app(CompanyContext::class)->current();
    }

    #[Computed]
    public function partners(): LengthAwarePaginator
    {
        $query = Partner::query()->with('person:id,first_name,last_name,document_type,document_number,email,mobile');

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($q) use ($term): void {
                $q->where('code', 'like', $term)
                    ->orWhereHas('person', fn ($p) => $p->where('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('document_number', 'like', $term));
            });
        }

        if ($this->statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($this->statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->orderBy('code')->paginate(10);
    }
};
?>

<div class="mx-auto max-w-6xl space-y-6">
    <x-ui.page-header
        title="Socios"
        :subtitle="$this->activeCompany ? 'Estructura societaria de ' . $this->activeCompany->trade_name . ' para control de participación y aportes.' : 'Selecciona una empresa activa para gestionar sus socios.'"
    >
        <x-slot:actions>
            @can('organization.partners.manage')
                @if ($this->activeCompany)
                    <x-ui.button variant="primary" wire:click="$dispatch('open-partner-modal')">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 5v14" />
                            <path d="M5 12h14" />
                        </svg>
                        Registrar socio
                    </x-ui.button>
                @endif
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
        <div class="flex flex-col gap-3 border-b border-border-subtle p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="relative w-full sm:max-w-xs">
                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8" />
                    <path d="m21 21-4.3-4.3" />
                </svg>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Buscar por código, nombre o CI..."
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated py-2 pl-9 pr-3 text-sm text-ink placeholder:text-ink-muted/65 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                />
            </div>

            <select wire:model.live="statusFilter" aria-label="Filtrar por estado"
                class="rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                <option value="">Todos los estados</option>
                <option value="active">Activos</option>
                <option value="inactive">Inactivos</option>
            </select>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border-subtle bg-canvas/50 text-xs font-semibold uppercase tracking-wider text-ink-muted">
                    <tr>
                        <th scope="col" class="px-5 py-3">Socio</th>
                        <th scope="col" class="px-5 py-3">Documento</th>
                        <th scope="col" class="px-5 py-3">Tipo</th>
                        <th scope="col" class="px-5 py-3 text-right">Participación</th>
                        <th scope="col" class="px-5 py-3">Ingreso</th>
                        <th scope="col" class="px-5 py-3">Estado</th>
                        <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @forelse ($this->partners as $partner)
                        <tr class="hover:bg-canvas/30">
                            <td class="px-5 py-3.5">
                                <div class="font-medium text-ink">{{ $partner->person?->full_name ?? '—' }}</div>
                                <div class="text-xs text-ink-muted tabular-nums">{{ $partner->code }}</div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-xs text-ink-muted tabular-nums">
                                @if ($partner->person)
                                    {{ $partner->person->document_type }}: {{ $partner->person->document_number }}
                                @else
                                    —
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 capitalize text-ink-muted">
                                {{ $partner->partner_type }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right font-medium text-ink tabular-nums">
                                {{ $partner->ownership_percentage !== null ? number_format((float) $partner->ownership_percentage, 2) . '%' : '—' }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-xs text-ink-muted tabular-nums">
                                {{ $partner->joined_at?->format('d/m/Y') ?? '—' }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <x-ui.badge :variant="$partner->is_active ? 'success' : 'neutral'">
                                    {{ $partner->is_active ? 'Activo' : 'Inactivo' }}
                                </x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                @can('organization.partners.manage')
                                    <div class="inline-flex items-center gap-1.5">
                                        <x-ui.button variant="ghost" class="!px-2.5 !py-1.5 text-xs" wire:click="$dispatch('open-partner-modal', { partnerId: {{ $partner->id }} })">
                                            Editar
                                        </x-ui.button>
                                        <x-ui.button variant="secondary" class="!px-2.5 !py-1.5 text-xs" wire:click="toggleStatus({{ $partner->id }})">
                                            {{ $partner->is_active ? 'Desactivar' : 'Activar' }}
                                        </x-ui.button>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <x-ui.empty-state
                                    title="Sin socios registrados"
                                    description="Registra primero las personas en Control de acceso y luego vincúlalas aquí como socios."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->partners->hasPages())
            <div class="border-t border-border-subtle px-5 py-3">
                {{ $this->partners->links() }}
            </div>
        @endif
    </section>

    <livewire:organization::partners.form-modal />
</div>
