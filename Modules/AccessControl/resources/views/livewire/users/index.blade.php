<?php

use App\Core\Auth\UserPermissionOverrideService;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\AccessControl\Application\Actions\ToggleUserStatusAction;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;

new #[Layout('layouts::app')] #[Title('Usuarios')] class extends Component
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

    #[On('user-saved')]
    #[On('user-permissions-saved')]
    public function handleUserSaved(string $message): void
    {
        $this->errorMessage = null;
        $this->feedbackMessage = $message;
        unset($this->users, $this->overrideCounts);
    }

    public function toggleStatus(int $userId, ToggleUserStatusAction $action): void
    {
        $actor = auth()->user();
        abort_if($actor === null || ! $actor->can('access_control.users.update'), 403);

        $company = $this->activeCompany;
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        $this->feedbackMessage = null;
        $this->errorMessage = null;

        try {
            $targetUser = User::query()
                ->whereHas('companies', fn ($q) => $q->where('companies.id', $company->id))
                ->findOrFail($userId);

            $updated = $action->execute($actor, $company, $targetUser);
            $this->feedbackMessage = $updated->status === 'active'
                ? "Usuario \"{$updated->name}\" reactivado."
                : "Usuario \"{$updated->name}\" suspendido.";
        } catch (ValidationException $e) {
            $this->errorMessage = $e->validator->errors()->first();
        }

        unset($this->users, $this->overrideCounts);
    }

    #[Computed]
    public function activeCompany(): ?Company
    {
        return app(CompanyContext::class)->current();
    }

    #[Computed]
    public function users(): LengthAwarePaginator
    {
        $company = $this->activeCompany;
        if ($company === null) {
            return User::query()->whereRaw('1 = 0')->paginate(10);
        }

        $query = User::query()
            ->whereHas('companies', fn ($q) => $q->where('companies.id', $company->id))
            ->with([
                'person:id,first_name,last_name,document_type,document_number',
                'roles' => fn ($q) => $q->where('roles.company_id', $company->id),
            ]);

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($q) use ($term): void {
                $q->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        return $query->orderBy('name')->paginate(10);
    }

    /**
     * @return array<int, array{grants: int, denies: int}>
     */
    #[Computed]
    public function overrideCounts(): array
    {
        $company = $this->activeCompany;
        if ($company === null) {
            return [];
        }

        $userIds = $this->users->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all();

        return app(UserPermissionOverrideService::class)->overrideCountsForUsers($company->id, $userIds);
    }
};
?>

<div class="mx-auto max-w-6xl space-y-6">
    <x-ui.page-header
        title="Usuarios"
        :subtitle="$this->activeCompany ? 'Cuentas de acceso, roles y permisos personalizados en ' . $this->activeCompany->trade_name . '.' : 'Selecciona una empresa activa para gestionar sus usuarios.'"
    >
        <x-slot:actions>
            @can('access_control.users.create')
                @if ($this->activeCompany)
                    <x-ui.button variant="primary" wire:click="$dispatch('open-user-modal')">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 5v14" />
                            <path d="M5 12h14" />
                        </svg>
                        Nuevo usuario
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
                    placeholder="Buscar por nombre o correo..."
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated py-2 pl-9 pr-3 text-sm text-ink placeholder:text-ink-muted/65 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                />
            </div>

            <select
                wire:model.live="statusFilter"
                aria-label="Filtrar por estado"
                class="rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
            >
                <option value="">Todos los estados</option>
                <option value="active">Activos</option>
                <option value="inactive">Inactivos</option>
                <option value="suspended">Suspendidos</option>
            </select>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border-subtle bg-canvas/50 text-xs font-semibold uppercase tracking-wider text-ink-muted">
                    <tr>
                        <th scope="col" class="px-5 py-3">Usuario</th>
                        <th scope="col" class="px-5 py-3">Persona</th>
                        <th scope="col" class="px-5 py-3">Roles / Excepciones</th>
                        <th scope="col" class="px-5 py-3">Último acceso</th>
                        <th scope="col" class="px-5 py-3">Estado</th>
                        <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @forelse ($this->users as $rowUser)
                        @php
                            [$statusLabel, $statusVariant] = match ($rowUser->status) {
                                'active' => ['Activo', 'success'],
                                'suspended' => ['Suspendido', 'error'],
                                default => ['Inactivo', 'neutral'],
                            };
                            $counts = $this->overrideCounts[$rowUser->id] ?? ['grants' => 0, 'denies' => 0];
                        @endphp
                        <tr class="hover:bg-canvas/30">
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-2">
                                    <span class="font-medium text-ink">{{ $rowUser->name }}</span>
                                    @if ($rowUser->is_super_admin)
                                        <x-ui.badge variant="warning">SuperAdmin</x-ui.badge>
                                    @endif
                                </div>
                                <div class="text-xs text-ink-muted">{{ $rowUser->email }}</div>
                            </td>
                            <td class="px-5 py-3.5 text-xs text-ink-muted">
                                @if ($rowUser->person)
                                    <div class="text-sm text-ink">{{ $rowUser->person->full_name }}</div>
                                    <div class="tabular-nums">{{ $rowUser->person->document_type }}: {{ $rowUser->person->document_number }}</div>
                                @else
                                    <span>Sin vincular</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="flex flex-wrap gap-1">
                                    @forelse ($rowUser->roles as $role)
                                        <x-ui.badge variant="primary">{{ $role->display_name ?: $role->name }}</x-ui.badge>
                                    @empty
                                        <span class="text-xs text-ink-muted/75">Sin rol</span>
                                    @endforelse
                                    @if ($counts['grants'] > 0)
                                        <x-ui.badge variant="success" class="tabular-nums">+{{ $counts['grants'] }} extra</x-ui.badge>
                                    @endif
                                    @if ($counts['denies'] > 0)
                                        <x-ui.badge variant="error" class="tabular-nums">−{{ $counts['denies'] }} quitado</x-ui.badge>
                                    @endif
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-xs text-ink-muted tabular-nums">
                                {{ $rowUser->last_login_at?->format('d/m/Y H:i') ?? 'Nunca' }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <x-ui.badge :variant="$statusVariant">{{ $statusLabel }}</x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    @can('access_control.roles.manage')
                                        @if (! $rowUser->is_super_admin && (auth()->user()?->is_super_admin || auth()->id() !== $rowUser->id))
                                            <x-ui.button variant="ghost" class="!px-2.5 !py-1.5 text-xs text-primary" wire:click="$dispatch('open-user-permissions-modal', { userId: {{ $rowUser->id }} })">
                                                Permisos
                                            </x-ui.button>
                                        @endif
                                    @endcan
                                    @can('access_control.users.update')
                                        <x-ui.button variant="ghost" class="!px-2.5 !py-1.5 text-xs" wire:click="$dispatch('open-user-modal', { userId: {{ $rowUser->id }} })">
                                            Editar
                                        </x-ui.button>
                                        <x-ui.button variant="secondary" class="!px-2.5 !py-1.5 text-xs" wire:click="toggleStatus({{ $rowUser->id }})">
                                            {{ $rowUser->status === 'active' ? 'Suspender' : 'Activar' }}
                                        </x-ui.button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-ui.empty-state
                                    title="Sin usuarios para mostrar"
                                    description="Crea un usuario o ajusta los filtros de búsqueda."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->users->hasPages())
            <div class="border-t border-border-subtle px-5 py-3">
                {{ $this->users->links() }}
            </div>
        @endif
    </section>

    <livewire:accesscontrol::users.form-modal />
    <livewire:accesscontrol::users.permissions-modal />
</div>
