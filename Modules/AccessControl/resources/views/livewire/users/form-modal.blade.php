<?php

use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\AccessControl\Application\Actions\SaveUserAction;
use Modules\AccessControl\Infrastructure\Persistence\Eloquent\Models\Person;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Branch;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

new class extends Component
{
    public bool $show = false;

    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public ?int $person_id = null;

    public ?int $default_branch_id = null;

    public string $status = 'active';

    public bool $must_change_password = false;

    /** @var list<int> */
    public array $selectedRoleIds = [];

    #[Computed]
    public function availablePeople(): Collection
    {
        return Person::query()
            ->where('is_active', true)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'document_type', 'document_number']);
    }

    #[Computed]
    public function availableBranches(): Collection
    {
        return Branch::query()
            ->where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    #[Computed]
    public function availableRoles(): Collection
    {
        $companyId = app(CompanyContext::class)->id();
        if ($companyId === null) {
            return collect();
        }

        return Role::query()
            ->where('company_id', $companyId)
            ->where('guard_name', 'web')
            ->orderByDesc('is_system')
            ->orderBy('display_name')
            ->get(['id', 'name', 'display_name', 'description']);
    }

    #[On('open-user-modal')]
    public function open(?int $userId = null): void
    {
        $this->resetValidation();
        $this->resetForm();

        $actor = auth()->user();
        abort_if($actor === null, 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        if ($userId !== null) {
            abort_unless($actor->can('access_control.users.update'), 403);

            $user = User::query()
                ->whereHas('companies', fn ($q) => $q->where('companies.id', $company->id))
                ->findOrFail($userId);

            $this->userId = $user->id;
            $this->name = $user->name;
            $this->email = $user->email;
            $this->person_id = $user->person_id;
            $this->default_branch_id = $user->default_branch_id;
            $this->status = (string) ($user->status ?? 'active');
            $this->must_change_password = (bool) $user->must_change_password;

            $registrar = app(PermissionRegistrar::class);
            $previousTeamId = $registrar->getPermissionsTeamId();
            try {
                $registrar->setPermissionsTeamId($company->id);
                $this->selectedRoleIds = $user->roles()
                    ->where('roles.company_id', $company->id)
                    ->pluck('roles.id')
                    ->map(fn ($id) => (int) $id)
                    ->values()
                    ->all();
            } finally {
                $registrar->setPermissionsTeamId($previousTeamId);
            }
        } else {
            abort_unless($actor->can('access_control.users.create'), 403);
            $this->default_branch_id = Branch::query()->where('is_main', true)->value('id');
        }

        $this->show = true;
    }

    public function save(SaveUserAction $action): void
    {
        $actor = auth()->user();
        abort_if($actor === null, 403);

        if ($this->userId !== null) {
            abort_unless($actor->can('access_control.users.update'), 403);
        } else {
            abort_unless($actor->can('access_control.users.create'), 403);
        }

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        $passwordRules = $this->userId === null
            ? ['required', 'string', 'min:8', 'max:100']
            : ['nullable', 'string', 'min:8', 'max:100'];

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->userId)],
            'password' => $passwordRules,
            'person_id' => ['nullable', 'integer'],
            'default_branch_id' => ['nullable', 'integer'],
            'status' => ['required', Rule::in(['active', 'inactive', 'suspended'])],
            'must_change_password' => ['boolean'],
            'selectedRoleIds' => ['array'],
            'selectedRoleIds.*' => ['integer'],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.unique' => 'Ya existe un usuario registrado con este correo.',
            'password.required' => 'La contraseña es obligatoria al crear un usuario.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
        ]);

        $targetUser = $this->userId !== null
            ? User::query()
                ->whereHas('companies', fn ($q) => $q->where('companies.id', $company->id))
                ->findOrFail($this->userId)
            : null;

        $saved = $action->execute($actor, $company, $validated, $this->selectedRoleIds, $targetUser);

        $this->show = false;
        $this->password = '';

        $message = $this->userId !== null
            ? "Usuario \"{$saved->name}\" actualizado correctamente."
            : "Usuario \"{$saved->name}\" creado correctamente.";

        $this->dispatch('user-saved', message: $message);
    }

    private function resetForm(): void
    {
        $this->userId = null;
        $this->name = '';
        $this->email = '';
        $this->password = '';
        $this->person_id = null;
        $this->default_branch_id = null;
        $this->status = 'active';
        $this->must_change_password = false;
        $this->selectedRoleIds = [];
    }
};
?>

<x-ui.modal
    name="user-form"
    wire:model="show"
    maxWidth="xl"
    :title="$userId ? 'Editar usuario' : 'Nuevo usuario'"
    subtitle="Configura las credenciales, persona vinculada y roles dentro de la empresa activa."
>
    <form id="user-form" wire:submit="save" class="space-y-5">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="user_name" class="mb-1 block text-xs font-medium text-ink">Nombre para mostrar *</label>
                <input id="user_name" type="text" wire:model="name"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('name') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="user_email" class="mb-1 block text-xs font-medium text-ink">Correo de acceso *</label>
                <input id="user_email" type="email" wire:model="email"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('email') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="user_password" class="mb-1 block text-xs font-medium text-ink">
                    {{ $userId ? 'Nueva contraseña (opcional)' : 'Contraseña *' }}
                </label>
                <input id="user_password" type="password" wire:model="password" autocomplete="new-password"
                    :placeholder="'{{ $userId ? 'Dejar vacío para mantener' : 'Mínimo 8 caracteres' }}'"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('password') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="user_status" class="mb-1 block text-xs font-medium text-ink">Estado *</label>
                <select id="user_status" wire:model="status"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="active">Activo</option>
                    <option value="inactive">Inactivo</option>
                    <option value="suspended">Suspendido</option>
                </select>
                @error('status') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="user_person" class="mb-1 block text-xs font-medium text-ink">Persona vinculada</label>
                <select id="user_person" wire:model="person_id"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="">Sin vincular</option>
                    @foreach ($this->availablePeople as $person)
                        <option value="{{ $person->id }}">
                            {{ $person->last_name }}, {{ $person->first_name }} ({{ $person->document_type }} {{ $person->document_number }})
                        </option>
                    @endforeach
                </select>
                @error('person_id') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="user_branch" class="mb-1 block text-xs font-medium text-ink">Sucursal por defecto</label>
                <select id="user_branch" wire:model="default_branch_id"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="">Sin definir</option>
                    @foreach ($this->availableBranches as $branch)
                        <option value="{{ $branch->id }}">{{ $branch->name }} ({{ $branch->code }})</option>
                    @endforeach
                </select>
                @error('default_branch_id') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
        </div>

        {{-- Roles en la empresa activa --}}
        <div class="border-t border-border-subtle pt-4">
            <h3 class="mb-2.5 text-xs font-semibold uppercase tracking-wider text-ink-muted">
                Roles en la empresa activa
            </h3>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                @foreach ($this->availableRoles as $role)
                    <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-border-subtle bg-surface-elevated px-3 py-2.5 text-sm transition-colors hover:border-border-strong">
                        <input
                            type="checkbox"
                            value="{{ $role->id }}"
                            wire:model="selectedRoleIds"
                            class="mt-0.5 h-4 w-4 rounded border-border-strong text-primary focus:ring-primary/30"
                        />
                        <span class="min-w-0">
                            <span class="block font-medium text-ink">{{ $role->display_name ?: $role->name }}</span>
                            @if ($role->description)
                                <span class="block text-xs text-ink-muted">{{ $role->description }}</span>
                            @endif
                        </span>
                    </label>
                @endforeach
            </div>
            @error('selectedRoleIds') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
        </div>

        <div class="border-t border-border-subtle pt-4">
            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                <input type="checkbox" wire:model="must_change_password" class="h-4 w-4 rounded border-border-strong text-primary focus:ring-primary/30" />
                <span>Exigir cambio de contraseña en el próximo ingreso</span>
            </label>
        </div>
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="user-form" variant="primary" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">{{ $userId ? 'Guardar cambios' : 'Crear usuario' }}</span>
            <span wire:loading wire:target="save">Guardando...</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
