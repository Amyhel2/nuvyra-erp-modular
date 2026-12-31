<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Organization\Application\Actions\ToggleBranchStatusAction;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Branch;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;

new #[Layout('layouts::app')] #[Title('Sucursales')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    #[On('branch-saved')]
    public function handleBranchSaved(string $message): void
    {
        $this->errorMessage = null;
        $this->feedbackMessage = $message;
        unset($this->branches);
    }

    public function toggleStatus(int $branchId, ToggleBranchStatusAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null || ! $user->can('organization.branches.manage'), 403);

        $this->feedbackMessage = null;
        $this->errorMessage = null;

        try {
            $branch = Branch::query()->findOrFail($branchId);
            $updated = $action->execute($user, $branch);
            $this->feedbackMessage = $updated->is_active
                ? "Sucursal \"{$updated->name}\" activada."
                : "Sucursal \"{$updated->name}\" desactivada.";
        } catch (ValidationException $e) {
            $this->errorMessage = $e->validator->errors()->first();
        }

        unset($this->branches);
    }

    #[Computed]
    public function activeCompany(): ?Company
    {
        return app(CompanyContext::class)->current();
    }

    #[Computed]
    public function branches(): LengthAwarePaginator
    {
        $query = Branch::query();

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($q) use ($term): void {
                $q->where('code', 'like', $term)
                    ->orWhere('name', 'like', $term)
                    ->orWhere('city', 'like', $term);
            });
        }

        if ($this->statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($this->statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->orderByDesc('is_main')->orderBy('code')->paginate(10);
    }
};
?>

<div class="mx-auto max-w-6xl space-y-6">
    <x-ui.page-header
        title="Sucursales"
        :subtitle="$this->activeCompany ? 'Sucursales pertenecientes a ' . $this->activeCompany->trade_name . ' (' . $this->activeCompany->code . ').' : 'Selecciona una empresa activa para gestionar sus sucursales.'"
    >
        <x-slot:actions>
            @can('organization.branches.manage')
                @if ($this->activeCompany)
                    <x-ui.button variant="primary" wire:click="$dispatch('open-branch-modal')">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 5v14" />
                            <path d="M5 12h14" />
                        </svg>
                        Nueva sucursal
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

    @if ($errorMessage)
        <x-ui.alert type="error" class="items-center">
            <div class="flex items-center justify-between gap-3">
                <span>{{ $errorMessage }}</span>
                <button type="button" wire:click="$set('errorMessage', null)" class="text-xs font-medium underline hover:opacity-80">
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
                    placeholder="Buscar por código, nombre o ciudad..."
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
                        <th scope="col" class="px-5 py-3">Sucursal</th>
                        <th scope="col" class="px-5 py-3">Ubicación</th>
                        <th scope="col" class="px-5 py-3">Contacto</th>
                        <th scope="col" class="px-5 py-3">Estado</th>
                        <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @forelse ($this->branches as $branch)
                        <tr class="hover:bg-canvas/30">
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-2">
                                    <span class="font-medium text-ink">{{ $branch->name }}</span>
                                    @if ($branch->is_main)
                                        <x-ui.badge variant="primary">Principal</x-ui.badge>
                                    @endif
                                </div>
                                <div class="mt-0.5 text-xs text-ink-muted tabular-nums">{{ $branch->code }}</div>
                            </td>
                            <td class="px-5 py-3.5 text-ink-muted">
                                <div>{{ $branch->city ?: '—' }}</div>
                                @if ($branch->address)
                                    <div class="text-xs">{{ $branch->address }}</div>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-xs text-ink-muted">
                                <div>{{ $branch->phone ?: '—' }}</div>
                                @if ($branch->email)
                                    <div>{{ $branch->email }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <x-ui.badge :variant="$branch->is_active ? 'success' : 'neutral'">
                                    {{ $branch->is_active ? 'Activa' : 'Inactiva' }}
                                </x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                @can('organization.branches.manage')
                                    <div class="inline-flex items-center gap-1.5">
                                        <x-ui.button variant="ghost" class="!px-2.5 !py-1.5 text-xs" wire:click="$dispatch('open-branch-modal', { branchId: {{ $branch->id }} })">
                                            Editar
                                        </x-ui.button>
                                        <x-ui.button
                                            variant="secondary"
                                            class="!px-2.5 !py-1.5 text-xs"
                                            wire:click="toggleStatus({{ $branch->id }})"
                                        >
                                            {{ $branch->is_active ? 'Desactivar' : 'Activar' }}
                                        </x-ui.button>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-ui.empty-state
                                    title="Sin sucursales para mostrar"
                                    description="Crea una sucursal o ajusta los filtros de búsqueda."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->branches->hasPages())
            <div class="border-t border-border-subtle px-5 py-3">
                {{ $this->branches->links() }}
            </div>
        @endif
    </section>

    <livewire:organization::branches.form-modal />
</div>
