<?php

use App\Core\Auth\UserPermissionOverrideService;
use App\Core\Modules\Models\Module;
use App\Core\Modules\ModuleAccessService;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\AccessControl\Application\Actions\SaveUserPermissionsAction;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

new class extends Component
{
    public bool $show = false;

    public ?int $userId = null;

    public string $userName = '';

    public string $userEmail = '';

    public bool $isSuperAdmin = false;

    /** @var list<string> */
    public array $roleLabels = [];

    /** @var list<string> */
    public array $inheritedPermissions = [];

    /**
     * Mapa: ['modulo.recurso.accion' => 'inherited' | 'grant' | 'deny']
     *
     * @var array<string, string>
     */
    public array $states = [];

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

        $groups = [];
        foreach ($permissions->groupBy('module_code') as $moduleCode => $items) {
            $groups[] = [
                'module_code' => (string) $moduleCode,
                'module_name' => $moduleNames[$moduleCode] ?? ucfirst((string) $moduleCode),
                'permissions' => $items->map(fn ($p) => [
                    'name' => $p->name,
                    'display_name' => $p->display_name ?: $p->name,
                ])->values()->all(),
            ];
        }

        return $groups;
    }

    #[On('open-user-permissions-modal')]
    public function open(int $userId): void
    {
        $this->resetValidation();

        $actor = auth()->user();
        abort_if($actor === null || ! $actor->can('access_control.roles.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        $targetUser = User::query()
            ->whereHas('companies', fn ($q) => $q->where('companies.id', $company->id))
            ->findOrFail($userId);

        $this->userId = $targetUser->id;
        $this->userName = $targetUser->name;
        $this->userEmail = $targetUser->email;
        $this->isSuperAdmin = (bool) $targetUser->is_super_admin;

        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();

        try {
            $registrar->setPermissionsTeamId($company->id);
            $registrar->forgetCachedPermissions();

            $targetUser->unsetRelation('roles')->unsetRelation('permissions');
            $roles = $targetUser->roles()->where('roles.company_id', $company->id)->get();
            $this->roleLabels = $roles->map(fn ($r) => (string) ($r->display_name ?: $r->name))->values()->all();
            $this->inheritedPermissions = $targetUser->getPermissionsViaRoles()->pluck('name')->unique()->values()->all();

            $directGrants = $targetUser->getDirectPermissions()->pluck('name')->all();
            $directDenies = app(UserPermissionOverrideService::class)->deniedPermissionNames($targetUser->id, $company->id);

            $states = [];
            foreach ($this->permissionGroups as $group) {
                foreach ($group['permissions'] as $perm) {
                    $name = $perm['name'];
                    if (in_array($name, $directDenies, true)) {
                        $states[$name] = 'deny';
                    } elseif (in_array($name, $directGrants, true)) {
                        $states[$name] = 'grant';
                    } else {
                        $states[$name] = 'inherited';
                    }
                }
            }

            $this->states = $states;
        } finally {
            $registrar->setPermissionsTeamId($previousTeamId);
            $registrar->forgetCachedPermissions();
        }

        $this->show = true;
    }

    public function setState(string $permissionName, string $state): void
    {
        if (! in_array($state, ['inherited', 'grant', 'deny'], true)) {
            return;
        }

        if (! array_key_exists($permissionName, $this->states)) {
            return;
        }

        $fromRole = in_array($permissionName, $this->inheritedPermissions, true);

        // No tiene sentido marcar "+ Extra" en un permiso ya heredado ni "− Quitar" en uno que el rol no incluye
        if ($fromRole && $state === 'grant') {
            return;
        }

        if (! $fromRole && $state === 'deny') {
            return;
        }

        // Toggle: si se vuelve a presionar el mismo estado (grant/deny), regresa a inherited
        if ($state !== 'inherited' && $this->states[$permissionName] === $state) {
            $this->states[$permissionName] = 'inherited';

            return;
        }

        $this->states[$permissionName] = $state;
    }

    public function resetAllToInherited(): void
    {
        foreach (array_keys($this->states) as $name) {
            $this->states[$name] = 'inherited';
        }
    }

    public function save(SaveUserPermissionsAction $action): void
    {
        $actor = auth()->user();
        abort_if($actor === null || ! $actor->can('access_control.roles.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        $targetUser = User::query()
            ->whereHas('companies', fn ($q) => $q->where('companies.id', $company->id))
            ->findOrFail((int) $this->userId);

        $action->execute($actor, $company, $targetUser, $this->states);

        $this->show = false;
        $this->dispatch('user-permissions-saved', message: "Permisos personalizados de \"{$targetUser->name}\" actualizados.");
    }
};
?>

<x-ui.modal
    name="user-permissions-form"
    wire:model="show"
    maxWidth="2xl"
    title="Personalizar permisos del usuario"
    :subtitle="$userName ? $userName . ' (' . $userEmail . ')' : null"
>
    @php
        $grantCount = count(array_filter($states, fn ($s) => $s === 'grant'));
        $denyCount = count(array_filter($states, fn ($s) => $s === 'deny'));
    @endphp

    @if ($isSuperAdmin)
        <x-ui.alert type="warning">
            Esta cuenta es <strong>SuperAdmin</strong> y siempre posee acceso total al sistema. No admite excepciones puntuales.
        </x-ui.alert>
    @else
        <div class="space-y-4">
            {{-- Resumen de herencia y excepciones --}}
            <div class="flex flex-col gap-3 rounded-lg border border-border-subtle bg-canvas/50 p-3.5 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0 text-xs">
                    <span class="text-ink-muted">Roles base:</span>
                    @if ($roleLabels !== [])
                        <span class="ml-1 font-medium text-ink">{{ implode(', ', $roleLabels) }}</span>
                    @else
                        <span class="ml-1 text-ink-muted">Sin rol asignado</span>
                    @endif
                    <div class="mt-1.5 flex flex-wrap items-center gap-2 tabular-nums">
                        <x-ui.badge variant="success">+{{ $grantCount }} extra(s)</x-ui.badge>
                        <x-ui.badge variant="error">−{{ $denyCount }} quitado(s)</x-ui.badge>
                    </div>
                </div>

                @if ($grantCount > 0 || $denyCount > 0)
                    <button
                        type="button"
                        wire:click="resetAllToInherited"
                        class="shrink-0 text-xs font-medium text-primary hover:underline"
                    >
                        Restablecer todo a heredado
                    </button>
                @endif
            </div>

            <p class="text-xs text-ink-muted">
                Los permisos pintados en <strong class="text-primary">azul (Heredado)</strong> vienen incluidos por su rol. Los que no tienen ninguna opción seleccionada no están habilitados para este usuario. Usa <strong class="text-success">+ Extra</strong> para añadir un permiso fuera del rol o <strong class="text-error">− Quitar</strong> para bloquear uno heredado.
            </p>

            {{-- Matriz agrupada por módulo activo --}}
            <div class="space-y-3">
                @foreach ($this->permissionGroups as $group)
                    <div class="overflow-hidden rounded-lg border border-border-subtle bg-surface-elevated">
                        <div class="border-b border-border-subtle bg-canvas/45 px-4 py-2">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-ink-muted">
                                {{ $group['module_name'] }}
                            </h3>
                        </div>

                        <div class="divide-y divide-border-subtle">
                            @foreach ($group['permissions'] as $perm)
                                @php
                                    $permName = $perm['name'];
                                    $fromRole = in_array($permName, $inheritedPermissions, true);
                                    $current = $states[$permName] ?? 'inherited';
                                @endphp
                                <div class="flex flex-col gap-2 px-4 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-sm font-medium text-ink">{{ $perm['display_name'] }}</span>
                                            <span class="text-[11px] font-medium {{ $fromRole ? 'text-success' : 'text-ink-muted/70' }}">
                                                {{ $fromRole ? 'Rol: ✓' : 'Rol: ✗' }}
                                            </span>
                                        </div>
                                        <div class="truncate text-[10px] text-ink-muted">{{ $permName }}</div>
                                    </div>

                                    {{-- Control segmentado de 3 estados --}}
                                    <div class="inline-flex shrink-0 overflow-hidden rounded-lg border border-border-strong bg-canvas/60 text-xs font-medium">
                                        @if ($fromRole)
                                            <button
                                                type="button"
                                                wire:click="setState('{{ $permName }}', 'inherited')"
                                                class="px-2.5 py-1.5 transition-colors {{ $current === 'inherited' ? 'bg-primary text-white' : 'text-ink-muted hover:text-ink hover:bg-surface' }}"
                                                title="Mantener permiso heredado del rol"
                                            >
                                                Heredado
                                            </button>
                                            <button
                                                type="button"
                                                disabled
                                                class="cursor-not-allowed border-l border-border-strong px-2.5 py-1.5 text-ink-muted/40"
                                                title="Ya incluido por el rol"
                                            >
                                                + Extra
                                            </button>
                                            <button
                                                type="button"
                                                wire:click="setState('{{ $permName }}', 'deny')"
                                                class="border-l border-border-strong px-2.5 py-1.5 transition-colors {{ $current === 'deny' ? 'bg-error text-white' : 'text-ink-muted hover:text-error hover:bg-red-50' }}"
                                                title="{{ $current === 'deny' ? 'Clic para restaurar permiso del rol' : 'Bloquear este permiso solo a este usuario' }}"
                                            >
                                                − Quitar
                                            </button>
                                        @else
                                            <button
                                                type="button"
                                                @disabled($current === 'inherited')
                                                wire:click="setState('{{ $permName }}', 'inherited')"
                                                class="px-2.5 py-1.5 transition-colors {{ $current === 'inherited' ? 'cursor-default text-ink-muted/45' : 'text-ink-muted hover:text-ink hover:bg-surface' }}"
                                                title="{{ $current === 'inherited' ? 'No incluido por el rol' : 'Clic para quitar permiso extra' }}"
                                            >
                                                Heredado
                                            </button>
                                            <button
                                                type="button"
                                                wire:click="setState('{{ $permName }}', 'grant')"
                                                class="border-l border-border-strong px-2.5 py-1.5 transition-colors {{ $current === 'grant' ? 'bg-success text-white' : 'text-ink-muted hover:text-success hover:bg-emerald-50' }}"
                                                title="{{ $current === 'grant' ? 'Clic para quitar permiso extra' : 'Conceder este permiso extra solo a este usuario' }}"
                                            >
                                                + Extra
                                            </button>
                                            <button
                                                type="button"
                                                disabled
                                                class="cursor-not-allowed border-l border-border-strong px-2.5 py-1.5 text-ink-muted/40"
                                                title="El rol no incluye este permiso"
                                            >
                                                − Quitar
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        @unless ($isSuperAdmin)
            <x-ui.button type="button" variant="primary" wire:click="save" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">Guardar excepciones</span>
                <span wire:loading wire:target="save">Guardando...</span>
            </x-ui.button>
        @endunless
    </x-slot:footer>
</x-ui.modal>
