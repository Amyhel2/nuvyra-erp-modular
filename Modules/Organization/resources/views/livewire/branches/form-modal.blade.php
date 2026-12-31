<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Organization\Application\Actions\SaveBranchAction;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Branch;

new class extends Component
{
    public bool $show = false;

    public ?int $branchId = null;

    public string $code = '';

    public string $name = '';

    public ?string $city = null;

    public ?string $address = null;

    public ?string $phone = null;

    public ?string $email = null;

    public bool $is_main = false;

    public bool $is_active = true;

    #[On('open-branch-modal')]
    public function open(?int $branchId = null): void
    {
        $this->resetValidation();
        $this->resetForm();

        $user = auth()->user();
        abort_if($user === null || ! $user->can('organization.branches.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        if ($branchId !== null) {
            $branch = Branch::query()->findOrFail($branchId);
            $this->branchId = $branch->id;
            $this->code = $branch->code;
            $this->name = $branch->name;
            $this->city = $branch->city;
            $this->address = $branch->address;
            $this->phone = $branch->phone;
            $this->email = $branch->email;
            $this->is_main = (bool) $branch->is_main;
            $this->is_active = (bool) $branch->is_active;
        }

        $this->show = true;
    }

    public function save(SaveBranchAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null || ! $user->can('organization.branches.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        $validated = $this->validate([
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('branches', 'code')
                    ->where('company_id', $company->id)
                    ->ignore($this->branchId),
            ],
            'name' => ['required', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'is_main' => ['boolean'],
            'is_active' => ['boolean'],
        ], [
            'code.required' => 'El código es obligatorio.',
            'code.unique' => 'Ya existe una sucursal con este código en la empresa activa.',
            'name.required' => 'El nombre de la sucursal es obligatorio.',
            'email.email' => 'Ingresa un correo válido.',
        ]);

        $validated['code'] = mb_strtoupper(trim($validated['code']));

        $branch = $this->branchId !== null
            ? Branch::query()->findOrFail($this->branchId)
            : null;

        $saved = $action->execute($user, $company, $validated, $branch);

        $this->show = false;

        $message = $this->branchId !== null
            ? "Sucursal \"{$saved->name}\" actualizada correctamente."
            : "Sucursal \"{$saved->name}\" registrada correctamente.";

        $this->dispatch('branch-saved', message: $message);
    }

    private function resetForm(): void
    {
        $this->branchId = null;
        $this->code = '';
        $this->name = '';
        $this->city = null;
        $this->address = null;
        $this->phone = null;
        $this->email = null;
        $this->is_main = false;
        $this->is_active = true;
    }
};
?>

<x-ui.modal
    name="branch-form"
    wire:model="show"
    maxWidth="lg"
    :title="$branchId ? 'Editar sucursal' : 'Nueva sucursal'"
    subtitle="Las sucursales se asocian automáticamente a la empresa activa."
>
    <form id="branch-form" wire:submit="save" class="space-y-4">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="branch_code" class="mb-1 block text-xs font-medium text-ink">Código *</label>
                <input id="branch_code" type="text" wire:model="code" placeholder="SUC-002"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('code') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="branch_name" class="mb-1 block text-xs font-medium text-ink">Nombre *</label>
                <input id="branch_name" type="text" wire:model="name" placeholder="Sucursal Norte"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('name') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="branch_city" class="mb-1 block text-xs font-medium text-ink">Ciudad</label>
                <input id="branch_city" type="text" wire:model="city" placeholder="Ej. Cochabamba"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>

            <div>
                <label for="branch_phone" class="mb-1 block text-xs font-medium text-ink">Teléfono</label>
                <input id="branch_phone" type="text" wire:model="phone" placeholder="+591 ..."
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
        </div>

        <div>
            <label for="branch_address" class="mb-1 block text-xs font-medium text-ink">Dirección</label>
            <input id="branch_address" type="text" wire:model="address" placeholder="Calle, avenida, referencia"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
        </div>

        <div>
            <label for="branch_email" class="mb-1 block text-xs font-medium text-ink">Correo de sucursal</label>
            <input id="branch_email" type="email" wire:model="email" placeholder="sucursal@empresa.com"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            @error('email') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
        </div>

        <div class="space-y-2.5 border-t border-border-subtle pt-4">
            <label class="flex cursor-pointer items-start gap-2.5 text-sm text-ink">
                <input type="checkbox" wire:model="is_main" class="mt-0.5 h-4 w-4 rounded border-border-strong text-primary focus:ring-primary/30" />
                <span>
                    <span class="font-medium">Marcar como sucursal principal (Casa Matriz)</span>
                    <span class="block text-xs text-ink-muted">Si se activa, las demás sucursales de esta empresa pasarán a secundarias.</span>
                </span>
            </label>

            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-border-strong text-primary focus:ring-primary/30" />
                <span>Sucursal activa</span>
            </label>
        </div>
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="branch-form" variant="primary" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">{{ $branchId ? 'Guardar cambios' : 'Crear sucursal' }}</span>
            <span wire:loading wire:target="save">Guardando...</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
