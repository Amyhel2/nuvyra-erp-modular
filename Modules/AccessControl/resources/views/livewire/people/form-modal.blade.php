<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\AccessControl\Application\Actions\SavePersonAction;
use Modules\AccessControl\Infrastructure\Persistence\Eloquent\Models\Person;

new class extends Component
{
    public bool $show = false;

    public ?int $personId = null;

    public string $first_name = '';

    public string $last_name = '';

    public string $document_type = 'CI';

    public string $document_number = '';

    public ?string $document_extension = null;

    public ?string $email = null;

    public ?string $phone = null;

    public ?string $mobile = null;

    public ?string $address = null;

    public ?string $birth_date = null;

    public bool $is_active = true;

    #[On('open-person-modal')]
    public function open(?int $personId = null): void
    {
        $this->resetValidation();
        $this->resetForm();

        $user = auth()->user();
        abort_if($user === null || ! $user->can('access_control.people.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        if ($personId !== null) {
            $person = Person::query()->findOrFail($personId);
            $this->personId = $person->id;
            $this->first_name = $person->first_name;
            $this->last_name = $person->last_name;
            $this->document_type = $person->document_type;
            $this->document_number = $person->document_number;
            $this->document_extension = $person->document_extension;
            $this->email = $person->email;
            $this->phone = $person->phone;
            $this->mobile = $person->mobile;
            $this->address = $person->address;
            $this->birth_date = $person->birth_date?->format('Y-m-d');
            $this->is_active = (bool) $person->is_active;
        }

        $this->show = true;
    }

    public function save(SavePersonAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null || ! $user->can('access_control.people.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        $validated = $this->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'document_type' => ['required', Rule::in(['CI', 'PASAPORTE', 'NIT', 'DNI', 'CE'])],
            'document_number' => [
                'required',
                'string',
                'max:40',
                Rule::unique('people', 'document_number')
                    ->where('company_id', $company->id)
                    ->where('document_type', $this->document_type)
                    ->ignore($this->personId),
            ],
            'document_extension' => ['nullable', 'string', 'max:15'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'mobile' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'birth_date' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ], [
            'first_name.required' => 'Los nombres son obligatorios.',
            'last_name.required' => 'Los apellidos son obligatorios.',
            'document_number.required' => 'El número de documento es obligatorio.',
            'document_number.unique' => 'Ya existe una persona con ese documento en la empresa activa.',
            'email.email' => 'Ingresa un correo electrónico válido.',
        ]);

        $person = $this->personId !== null
            ? Person::query()->findOrFail($this->personId)
            : null;

        $saved = $action->execute($user, $company, $validated, $person);

        $this->show = false;

        $message = $this->personId !== null
            ? "Persona \"{$saved->full_name}\" actualizada correctamente."
            : "Persona \"{$saved->full_name}\" registrada correctamente.";

        $this->dispatch('person-saved', message: $message);
    }

    private function resetForm(): void
    {
        $this->personId = null;
        $this->first_name = '';
        $this->last_name = '';
        $this->document_type = 'CI';
        $this->document_number = '';
        $this->document_extension = null;
        $this->email = null;
        $this->phone = null;
        $this->mobile = null;
        $this->address = null;
        $this->birth_date = null;
        $this->is_active = true;
    }
};
?>

<x-ui.modal
    name="person-form"
    wire:model="show"
    maxWidth="xl"
    :title="$personId ? 'Editar persona' : 'Nueva persona'"
    subtitle="Las personas pueden vincularse a usuarios, socios, empleados o contactos sin duplicar datos."
>
    <form id="person-form" wire:submit="save" class="space-y-4">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="person_first_name" class="mb-1 block text-xs font-medium text-ink">Nombres *</label>
                <input id="person_first_name" type="text" wire:model="first_name"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('first_name') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="person_last_name" class="mb-1 block text-xs font-medium text-ink">Apellidos *</label>
                <input id="person_last_name" type="text" wire:model="last_name"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('last_name') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-6">
            <div class="sm:col-span-2">
                <label for="person_doc_type" class="mb-1 block text-xs font-medium text-ink">Tipo doc. *</label>
                <select id="person_doc_type" wire:model="document_type"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="CI">CI</option>
                    <option value="PASAPORTE">Pasaporte</option>
                    <option value="NIT">NIT</option>
                    <option value="DNI">DNI</option>
                    <option value="CE">CE</option>
                </select>
            </div>

            <div class="sm:col-span-3">
                <label for="person_doc_number" class="mb-1 block text-xs font-medium text-ink">Número documento *</label>
                <input id="person_doc_number" type="text" wire:model="document_number"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('document_number') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-1">
                <label for="person_doc_ext" class="mb-1 block text-xs font-medium text-ink">Ext.</label>
                <input id="person_doc_ext" type="text" wire:model="document_extension" placeholder="SC"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm uppercase text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="person_email" class="mb-1 block text-xs font-medium text-ink">Correo electrónico</label>
                <input id="person_email" type="email" wire:model="email"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('email') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="person_birth_date" class="mb-1 block text-xs font-medium text-ink">Fecha de nacimiento</label>
                <input id="person_birth_date" type="date" wire:model="birth_date"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="person_mobile" class="mb-1 block text-xs font-medium text-ink">Celular</label>
                <input id="person_mobile" type="text" wire:model="mobile" placeholder="+591 ..."
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>

            <div>
                <label for="person_phone" class="mb-1 block text-xs font-medium text-ink">Teléfono fijo</label>
                <input id="person_phone" type="text" wire:model="phone"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
        </div>

        <div>
            <label for="person_address" class="mb-1 block text-xs font-medium text-ink">Dirección</label>
            <input id="person_address" type="text" wire:model="address"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
        </div>

        <div class="border-t border-border-subtle pt-4">
            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-border-strong text-primary focus:ring-primary/30" />
                <span>Persona activa</span>
            </label>
        </div>
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="person-form" variant="primary" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">{{ $personId ? 'Guardar cambios' : 'Registrar persona' }}</span>
            <span wire:loading wire:target="save">Guardando...</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
