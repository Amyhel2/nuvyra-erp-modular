<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\AccessControl\Application\Actions\DeleteRoleAction;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Spatie\Permission\Models\Role;

new #[Layout('layouts::app')] #[Title('Roles y permisos')] class extends Component
{
    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    #[On('role-saved')]
    public function handleRoleSaved(string $message): void
    {
        $this->errorMessage = null;
        $this->feedbackMessage = $message;
        unset($this->roles);
    }

    public function deleteRole(int $roleId, DeleteRoleAction $action): void
    {
        $actor = auth()->user();
        abort_if($actor === null || ! $actor->can('access_control.roles.manage'), 403);

        $company = $this->activeCompany;
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        $this->feedbackMessage = null;
        $this->errorMessage = null;

        try {
            $role = Role::query()->where('company_id', $company->id)->findOrFail($roleId);
            $label = $role->display_name ?: $role->name;
            $action->execute($actor, $company, $role);
            $this->feedbackMessage = "Rol \"{$label}\" eliminado correctamente.";
        } catch (ValidationException $e) {
            $this->errorMessage = $e->validator->errors()->first();
        }

        unset($this->roles);
    }

    #[Computed]
    public function activeCompany(): ?Company
    {
        return app(CompanyContext::class)->current();
    }

    /**
     * @return Collection<int, Role>
     */
    #[Computed]
    public function roles(): Collection
    {
        $company = $this->activeCompany;
        if ($company === null) {
            return collect();
        }

        return Role::query()
            ->where('company_id', $company->id)
            ->where('guard_name', 'web')
            ->withCount('permissions')
            ->orderByDesc('is_system')
            ->orderBy('display_name')
            ->get();
    }
};
?>

<div class="mx-auto max-w-6xl space-y-6">
    <x-ui.page-header
        title="Roles y permisos"
        :subtitle="$this->activeCompany ? 'Configura los niveles de acceso de ' . $this->activeCompany->trade_name . ' por módulo activo.' : 'Selecciona una empresa activa para gestionar sus roles.'"
    >
        <x-slot:actions>
            @can('access_control.roles.manage')
                @if ($this->activeCompany)
                    <x-ui.button variant="primary" wire:click="$dispatch('open-role-modal')">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 5v14" />
                            <path d="M5 12h14" />
                        </svg>
                        Nuevo rol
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
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border-subtle bg-canvas/50 text-xs font-semibold uppercase tracking-wider text-ink-muted">
                    <tr>
                        <th scope="col" class="px-5 py-3">Rol</th>
                        <th scope="col" class="px-5 py-3">Descripción</th>
                        <th scope="col" class="px-5 py-3 text-center">Permisos</th>
                        <th scope="col" class="px-5 py-3">Tipo</th>
                        <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @forelse ($this->roles as $role)
                        <tr class="hover:bg-canvas/30">
                            <td class="px-5 py-3.5">
                                <div class="font-medium text-ink">{{ $role->display_name ?: $role->name }}</div>
                                <div class="text-xs text-ink-muted">{{ $role->name }}</div>
                            </td>
                            <td class="px-5 py-3.5 text-ink-muted">
                                {{ $role->description ?: '—' }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-center font-medium text-ink tabular-nums">
                                {{ $role->permissions_count }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <x-ui.badge :variant="$role->is_system ? 'primary' : 'neutral'">
                                    {{ $role->is_system ? 'Sistema' : 'Personalizado' }}
                                </x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                @can('access_control.roles.manage')
                                    <div class="inline-flex items-center gap-1.5">
                                        <x-ui.button variant="ghost" class="!px-2.5 !py-1.5 text-xs" wire:click="$dispatch('open-role-modal', { roleId: {{ $role->id }} })">
                                            Editar / Permisos
                                        </x-ui.button>
                                        @unless ($role->is_system)
                                            <x-ui.button
                                                variant="secondary"
                                                class="!px-2.5 !py-1.5 text-xs text-error hover:bg-red-50"
                                                wire:click="deleteRole({{ $role->id }})"
                                                wire:confirm="¿Eliminar este rol personalizado?"
                                            >
                                                Eliminar
                                            </x-ui.button>
                                        @endunless
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-ui.empty-state
                                    title="Sin roles registrados"
                                    description="Crea un rol personalizado para controlar el acceso de tus usuarios."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <livewire:accesscontrol::roles.form-modal />
</div>
