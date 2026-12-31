<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\AccessControl\Application\Actions\TogglePersonStatusAction;
use Modules\AccessControl\Infrastructure\Persistence\Eloquent\Models\Person;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;

new #[Layout('layouts::app')] #[Title('Personas')] class extends Component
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

    #[On('person-saved')]
    public function handlePersonSaved(string $message): void
    {
        $this->feedbackMessage = $message;
        unset($this->people);
    }

    public function toggleStatus(int $personId, TogglePersonStatusAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null || ! $user->can('access_control.people.manage'), 403);

        $person = Person::query()->findOrFail($personId);
        $updated = $action->execute($user, $person);

        $this->feedbackMessage = $updated->is_active
            ? "Persona \"{$updated->full_name}\" activada."
            : "Persona \"{$updated->full_name}\" desactivada.";

        unset($this->people);
    }

    #[Computed]
    public function activeCompany(): ?Company
    {
        return app(CompanyContext::class)->current();
    }

    #[Computed]
    public function people(): LengthAwarePaginator
    {
        $query = Person::query()->with('user:id,person_id,email,status');

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($q) use ($term): void {
                $q->where('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('document_number', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        if ($this->statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($this->statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->orderBy('last_name')->orderBy('first_name')->paginate(10);
    }
};
?>

<div class="mx-auto max-w-6xl space-y-6">
    <x-ui.page-header
        title="Personas"
        :subtitle="$this->activeCompany ? 'Registro único de personas en ' . $this->activeCompany->trade_name . ' (reutilizable para usuarios, socios o empleados).' : 'Selecciona una empresa activa para gestionar sus personas.'"
    >
        <x-slot:actions>
            @can('access_control.people.manage')
                @if ($this->activeCompany)
                    <x-ui.button variant="primary" wire:click="$dispatch('open-person-modal')">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 5v14" />
                            <path d="M5 12h14" />
                        </svg>
                        Nueva persona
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
                    placeholder="Buscar por nombre, CI o correo..."
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated py-2 pl-9 pr-3 text-sm text-ink placeholder:text-ink-muted/65 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                />
            </div>

            <select
                wire:model.live="statusFilter"
                aria-label="Filtrar por estado"
                class="rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
            >
                <option value="">Todos los estados</option>
                <option value="active">Activas</option>
                <option value="inactive">Inactivas</option>
            </select>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border-subtle bg-canvas/50 text-xs font-semibold uppercase tracking-wider text-ink-muted">
                    <tr>
                        <th scope="col" class="px-5 py-3">Persona</th>
                        <th scope="col" class="px-5 py-3">Documento</th>
                        <th scope="col" class="px-5 py-3">Contacto</th>
                        <th scope="col" class="px-5 py-3">Usuario</th>
                        <th scope="col" class="px-5 py-3">Estado</th>
                        <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @forelse ($this->people as $person)
                        <tr class="hover:bg-canvas/30">
                            <td class="px-5 py-3.5 font-medium text-ink">
                                {{ $person->full_name }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-ink-muted tabular-nums">
                                <span class="text-xs font-medium text-ink">{{ $person->document_type }}:</span>
                                {{ $person->document_number }}@if($person->document_extension) {{ $person->document_extension }}@endif
                            </td>
                            <td class="px-5 py-3.5 text-xs text-ink-muted">
                                <div>{{ $person->email ?: '—' }}</div>
                                <div>{{ $person->mobile ?: ($person->phone ?: '—') }}</div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                @if ($person->user)
                                    <x-ui.badge variant="primary">{{ $person->user->email }}</x-ui.badge>
                                @else
                                    <span class="text-xs text-ink-muted/75">Sin cuenta</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <x-ui.badge :variant="$person->is_active ? 'success' : 'neutral'">
                                    {{ $person->is_active ? 'Activa' : 'Inactiva' }}
                                </x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                @can('access_control.people.manage')
                                    <div class="inline-flex items-center gap-1.5">
                                        <x-ui.button variant="ghost" class="!px-2.5 !py-1.5 text-xs" wire:click="$dispatch('open-person-modal', { personId: {{ $person->id }} })">
                                            Editar
                                        </x-ui.button>
                                        <x-ui.button variant="secondary" class="!px-2.5 !py-1.5 text-xs" wire:click="toggleStatus({{ $person->id }})">
                                            {{ $person->is_active ? 'Desactivar' : 'Activar' }}
                                        </x-ui.button>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-ui.empty-state
                                    title="Sin personas registradas"
                                    description="Registra una persona para vincularla a usuarios del sistema o futuros socios."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->people->hasPages())
            <div class="border-t border-border-subtle px-5 py-3">
                {{ $this->people->links() }}
            </div>
        @endif
    </section>

    <livewire:accesscontrol::people.form-modal />
</div>
