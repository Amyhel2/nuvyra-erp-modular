<?php

use App\Core\Modules\Models\Module;
use App\Core\Modules\ModuleAccessService;
use App\Core\Tenancy\CompanyContext;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\AccessControl\Application\Actions\SaveRoleAction;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

new class extends Component
{
    public bool $show = false;

    public ?int $roleId = null;

    public string $name = '';

    public string $display_name = '';

    public ?string $description = null;

    public bool $isSystem = false;

    /** @var list<string> */
    public array $selectedPermissions = [];

    /**
     * @return list<array{module_code: string, module_name: string, permissions: list<array{name: string, display_name: string}>}>
     */
    #[Computed]
    public function permissionGroups(): array
    {
        $companyId = app(CompanyContext::class)->id();
        if ($companyId === null) {
            return [];
        }

        $enabledCodes = app(ModuleAccessService::class)->enabledModuleCodes($companyId);
        if ($enabledCodes === []) {
            return [];
        }

        $moduleNames = Module::query()
            ->whereIn('code', $enabledCodes)
            ->orderBy('sort_order')
            ->pluck('name', 'code')
            ->all();

        $permissions = Permission::query()
            ->whereIn('module_code', $enabledCodes)
            ->orderBy('module_code')
            ->orderBy('resource')
            ->orderBy('action')
            ->get(['name', 'display_name', 'module_code']);

        $grouped = [];
        foreach ($permissions->groupBy('module_code') as $moduleCode => $items) {
            $grouped[] = [
                'module_code' => (string) $moduleCode,
                'module_name' => $moduleNames[$moduleCode] ?? ucfirst((string) $moduleCode),
                'permissions' => $items->map(fn ($p) => [
                    'name' => $p->name,
                    'display_name' => $p->display_name ?: $p->name,
                ])->values()->all(),
            ];
        }

        return $grouped;
    }

    #[On('open-role-modal')]
    public function open(?int $roleId = null): void
    {
        $this->resetValidation();
        $this->resetForm();

        $actor = auth()->user();
        abort_if($actor === null || ! $actor->can('access_control.roles.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        if ($roleId !== null) {
            $role = Role::query()
                ->where('company_id', $company->id)
                ->findOrFail($roleId);

            $this->roleId = $role->id;
            $this->name = $role->name;
            $this->display_name = (string) ($role->display_name ?: $role->name);
            $this->description = $role->description;
            $this->isSystem = (bool) $role->is_system;

            $enabledCodes = app(ModuleAccessService::class)->enabledModuleCodes($company->id);
            $this->selectedPermissions = $role->permissions()
                ->whereIn('module_code', $enabledCodes)
                ->pluck('name')
                ->values()
                ->all();
        }

        $this->show = true;
    }

    public function toggleModuleGroup(string $moduleCode): void
    {
        $groupPermissions = collect($this->permissionGroups)
            ->firstWhere('module_code', $moduleCode)['permissions'] ?? [];

        $names = array_column($groupPermissions, 'name');
        $allSelected = $names !== [] && count(array_intersect($names, $this->selectedPermissions)) === count($names);

        if ($allSelected) {
            $this->selectedPermissions = array_values(array_diff($this->selectedPermissions, $names));
        } else {
            $this->selectedPermissions = array_values(array_unique(array_merge($this->selectedPermissions, $names)));
        }
    }

    public function save(SaveRoleAction $action): void
    {
        $actor = auth()->user();
        abort_if($actor === null || ! $actor->can('access_control.roles.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        $rules = [
            'display_name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'selectedPermissions' => ['array'],
            'selectedPermissions.*' => ['string'],
        ];

        if (! $this->isSystem) {
            $rules['name'] = [
                'nullable',
                'string',
                'max:100',
                'alpha_dash:ascii',
                Rule::unique(config('permission.table_names.roles', 'roles'), 'name')
                    ->where('company_id', $company->id)
                    ->where('guard_name', 'web')
                    ->ignore($this->roleId),
            ];
        }

        $validated = $this->validate($rules, [
            'display_name.required' => 'El nombre visible del rol es obligatorio.',
            'name.unique' => 'Ya existe un rol con ese código en la empresa activa.',
            'name.alpha_dash' => 'El código solo puede contener letras, números, guiones y guiones bajos.',
        ]);

        $role = $this->roleId !== null
            ? Role::query()->where('company_id', $company->id)->findOrFail($this->roleId)
            : null;

        $saved = $action->execute($actor, $company, $validated, $this->selectedPermissions, $role);

        $this->show = false;

        $message = $this->roleId !== null
            ? "Rol \"{$saved->display_name}\" y sus permisos actualizados."
            : "Rol \"{$saved->display_name}\" creado correctamente.";

        $this->dispatch('role-saved', message: $message);
    }

    private function resetForm(): void
    {
        $this->roleId = null;
        $this->name = '';
        $this->display_name = '';
        $this->description = null;
        $this->isSystem = false;
        $this->selectedPermissions = [];
    }
};
?>

<x-ui.modal
    name="role-form"
    wire:model="show"
    maxWidth="2xl"
    :title="$roleId ? 'Editar rol y permisos' : 'Nuevo rol'"
    subtitle="Solo se muestran los permisos de los módulos habilitados para la empresa activa."
>
    <form id="role-form" wire:submit="save" class="space-y-5">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="role_display_name" class="mb-1 block text-xs font-medium text-ink">Nombre visible *</label>
                <input id="role_display_name" type="text" wire:model="display_name" placeholder="Ej. Encargado de compras"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('display_name') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="role_name" class="mb-1 block text-xs font-medium text-ink">
                    Código interno {{ $isSystem ? '(protegido)' : '(opcional)' }}
                </label>
                <input
                    id="role_name"
                    type="text"
                    wire:model="name"
                    @disabled($isSystem)
                    placeholder="Se genera automáticamente"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink disabled:cursor-not-allowed disabled:bg-canvas/70 disabled:text-ink-muted focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                />
                @error('name') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label for="role_description" class="mb-1 block text-xs font-medium text-ink">Descripción</label>
            <input id="role_description" type="text" wire:model="description" placeholder="Alcance y responsabilidades del rol"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
        </div>

        {{-- Matriz de permisos por módulo activo --}}
        <div class="space-y-3 border-t border-border-subtle pt-4">
            <div class="flex items-center justify-between">
                <h3 class="text-xs font-semibold uppercase tracking-wider text-ink-muted">
                    Permisos por módulo activo
                </h3>
                <span class="text-xs text-ink-muted tabular-nums">
                    {{ count($selectedPermissions) }} seleccionado(s)
                </span>
            </div>

            @forelse ($this->permissionGroups as $group)
                @php
                    $groupNames = array_column($group['permissions'], 'name');
                    $allChecked = $groupNames !== [] && count(array_intersect($groupNames, $selectedPermissions)) === count($groupNames);
                @endphp
                <div class="rounded-lg border border-border-subtle bg-surface-elevated">
                    <div class="flex items-center justify-between border-b border-border-subtle bg-canvas/45 px-4 py-2.5">
                        <span class="text-xs font-semibold text-ink">{{ $group['module_name'] }}</span>
                        <button
                            type="button"
                            wire:click="toggleModuleGroup('{{ $group['module_code'] }}')"
                            class="text-xs font-medium text-primary hover:underline"
                        >
                            {{ $allChecked ? 'Desmarcar todos' : 'Marcar todos' }}
                        </button>
                    </div>
                    <div class="grid grid-cols-1 gap-2 p-3.5 sm:grid-cols-2">
                        @foreach ($group['permissions'] as $perm)
                            <label class="flex cursor-pointer items-center gap-2.5 rounded-md px-2 py-1.5 text-sm text-ink hover:bg-canvas/50">
                                <input
                                    type="checkbox"
                                    value="{{ $perm['name'] }}"
                                    wire:model="selectedPermissions"
                                    class="h-4 w-4 rounded border-border-strong text-primary focus:ring-primary/30"
                                />
                                <span class="min-w-0">
                                    <span class="block text-sm leading-tight">{{ $perm['display_name'] }}</span>
                                    <span class="block truncate text-[10px] text-ink-muted">{{ $perm['name'] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @empty
                <p class="rounded-lg border border-border-subtle bg-canvas/40 px-4 py-3 text-xs text-ink-muted">
                    No hay módulos activos con permisos configurables para esta empresa.
                </p>
            @endforelse
        </div>
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="role-form" variant="primary" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">{{ $roleId ? 'Guardar rol' : 'Crear rol' }}</span>
            <span wire:loading wire:target="save">Guardando...</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
