<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\AccessControl\Infrastructure\Persistence\Eloquent\Models\Person;
use Modules\Organization\Application\Actions\SavePartnerAction;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Partner;

new class extends Component
{
    public bool $show = false;

    public ?int $partnerId = null;

    public ?int $person_id = null;

    public string $code = '';

    public string $partner_type = 'socio';

    public ?string $ownership_percentage = null;

    public ?string $joined_at = null;

    public ?string $notes = null;

    public bool $is_active = true;

    #[Computed]
    public function availablePeople(): Collection
    {
        return Person::query()
            ->where('is_active', true)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'document_type', 'document_number']);
    }

    #[On('open-partner-modal')]
    public function open(?int $partnerId = null): void
    {
        $this->resetValidation();
        $this->resetForm();

        $user = auth()->user();
        abort_if($user === null || ! $user->can('organization.partners.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        if ($partnerId !== null) {
            $partner = Partner::query()->findOrFail($partnerId);
            $this->partnerId = $partner->id;
            $this->person_id = $partner->person_id;
            $this->code = $partner->code;
            $this->partner_type = $partner->partner_type;
            $this->ownership_percentage = $partner->ownership_percentage !== null ? (string) $partner->ownership_percentage : null;
            $this->joined_at = $partner->joined_at?->format('Y-m-d');
            $this->notes = $partner->notes;
            $this->is_active = (bool) $partner->is_active;
        }

        $this->show = true;
    }

    public function save(SavePartnerAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null || ! $user->can('organization.partners.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        $validated = $this->validate([
            'person_id' => [
                'required',
                'integer',
                Rule::unique('partners', 'person_id')
                    ->where('company_id', $company->id)
                    ->ignore($this->partnerId),
            ],
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('partners', 'code')
                    ->where('company_id', $company->id)
                    ->ignore($this->partnerId),
            ],
            'partner_type' => ['required', Rule::in(['socio', 'accionista', 'fundador', 'inversionista'])],
            'ownership_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'joined_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ], [
            'person_id.required' => 'Selecciona la persona correspondiente al socio.',
            'person_id.unique' => 'Esta persona ya está registrada como socio en la empresa.',
            'code.required' => 'El código del socio es obligatorio.',
            'code.unique' => 'Ya existe un socio con este código en la empresa.',
            'ownership_percentage.max' => 'El porcentaje no puede superar 100%.',
        ]);

        $partner = $this->partnerId !== null
            ? Partner::query()->findOrFail($this->partnerId)
            : null;

        $saved = $action->execute($user, $company, $validated, $partner);

        $this->show = false;

        $name = $saved->person?->full_name ?? $saved->code;
        $message = $this->partnerId !== null
            ? "Socio \"{$name}\" actualizado correctamente."
            : "Socio \"{$name}\" registrado correctamente.";

        $this->dispatch('partner-saved', message: $message);
    }

    private function resetForm(): void
    {
        $this->partnerId = null;
        $this->person_id = null;
        $this->code = '';
        $this->partner_type = 'socio';
        $this->ownership_percentage = null;
        $this->joined_at = null;
        $this->notes = null;
        $this->is_active = true;
    }
};
?>

<x-ui.modal
    name="partner-form"
    wire:model="show"
    maxWidth="lg"
    :title="$partnerId ? 'Editar socio' : 'Registrar socio'"
    subtitle="Vincula una persona registrada en Control de acceso como socio de la empresa."
>
    <form id="partner-form" wire:submit="save" class="space-y-4">
        <div>
            <label for="partner_person" class="mb-1 block text-xs font-medium text-ink">Persona *</label>
            <select id="partner_person" wire:model="person_id"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                <option value="">Selecciona una persona...</option>
                @foreach ($this->availablePeople as $person)
                    <option value="{{ $person->id }}">
                        {{ $person->last_name }}, {{ $person->first_name }} ({{ $person->document_type }} {{ $person->document_number }})
                    </option>
                @endforeach
            </select>
            @error('person_id') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="partner_code" class="mb-1 block text-xs font-medium text-ink">Código *</label>
                <input id="partner_code" type="text" wire:model="code" placeholder="SOC-001"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('code') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="partner_type" class="mb-1 block text-xs font-medium text-ink">Tipo *</label>
                <select id="partner_type" wire:model="partner_type"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="socio">Socio</option>
                    <option value="fundador">Fundador</option>
                    <option value="accionista">Accionista</option>
                    <option value="inversionista">Inversionista</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="partner_pct" class="mb-1 block text-xs font-medium text-ink">% Participación (opcional)</label>
                <input id="partner_pct" type="number" step="0.01" min="0" max="100" wire:model="ownership_percentage" placeholder="Ej. 25.00"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('ownership_percentage') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="partner_joined" class="mb-1 block text-xs font-medium text-ink">Fecha de ingreso</label>
                <input id="partner_joined" type="date" wire:model="joined_at"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
        </div>

        <div>
            <label for="partner_notes" class="mb-1 block text-xs font-medium text-ink">Observaciones</label>
            <input id="partner_notes" type="text" wire:model="notes" placeholder="Notas internas opcionales"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
        </div>

        <div class="border-t border-border-subtle pt-4">
            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-border-strong text-primary focus:ring-primary/30" />
                <span>Socio activo</span>
            </label>
        </div>
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="partner-form" variant="primary" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">{{ $partnerId ? 'Guardar cambios' : 'Registrar socio' }}</span>
            <span wire:loading wire:target="save">Guardando...</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
