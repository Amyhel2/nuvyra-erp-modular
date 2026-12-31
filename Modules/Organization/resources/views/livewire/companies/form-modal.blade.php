<?php

use App\Core\Modules\Models\Plan;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Organization\Application\Actions\SaveCompanyAction;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;

new class extends Component
{
    public bool $show = false;

    public ?int $companyId = null;

    public string $code = '';

    public string $legal_name = '';

    public string $trade_name = '';

    public string $tax_id_type = 'NIT';

    public ?string $tax_id = null;

    public ?string $legal_nature = null;

    public ?string $economic_activity = null;

    public ?string $email = null;

    public ?string $phone = null;

    public ?string $website = null;

    public string $country_code = 'BO';

    public ?string $state_region = null;

    public ?string $city = null;

    public ?string $address = null;

    public ?int $base_currency_id = null;

    public ?int $plan_id = null;

    public string $timezone = 'America/La_Paz';

    public string $status = 'active';

    #[Computed]
    public function currencies(): Collection
    {
        return Currency::query()
            ->where('is_active', true)
            ->orderByDesc('is_base')
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'symbol']);
    }

    #[Computed]
    public function plans(): Collection
    {
        return Plan::query()
            ->where('is_active', true)
            ->orderBy('monthly_price')
            ->get(['id', 'code', 'name']);
    }

    #[On('open-company-modal')]
    public function open(?int $companyId = null): void
    {
        $this->resetValidation();
        $this->resetForm();

        $user = auth()->user();
        abort_if($user === null, 403);

        if ($companyId !== null) {
            abort_unless($user->can('organization.companies.update'), 403);

            $company = Company::query()->findOrFail($companyId);
            $this->companyId = $company->id;
            $this->code = $company->code;
            $this->legal_name = $company->legal_name;
            $this->trade_name = $company->trade_name;
            $this->tax_id_type = $company->tax_id_type;
            $this->tax_id = $company->tax_id;
            $this->legal_nature = $company->legal_nature;
            $this->economic_activity = $company->economic_activity;
            $this->email = $company->email;
            $this->phone = $company->phone;
            $this->website = $company->website;
            $this->country_code = $company->country_code;
            $this->state_region = $company->state_region;
            $this->city = $company->city;
            $this->address = $company->address;
            $this->base_currency_id = $company->base_currency_id;
            $this->plan_id = $company->plan_id;
            $this->timezone = $company->timezone;
            $this->status = $company->status;
        } else {
            abort_unless($user->can('organization.companies.create'), 403);

            $this->base_currency_id = Currency::query()->where('is_base', true)->value('id');
            $this->plan_id = Plan::query()->where('code', 'inicial')->value('id');
        }

        $this->show = true;
    }

    public function save(SaveCompanyAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null, 403);

        if ($this->companyId !== null) {
            abort_unless($user->can('organization.companies.update'), 403);
        } else {
            abort_unless($user->can('organization.companies.create'), 403);
        }

        $validated = $this->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('companies', 'code')->ignore($this->companyId)],
            'legal_name' => ['required', 'string', 'max:180'],
            'trade_name' => ['required', 'string', 'max:180'],
            'tax_id_type' => ['required', Rule::in(['NIT', 'RUC', 'RFC', 'CUIT', 'EIN', 'OTRO'])],
            'tax_id' => ['nullable', 'string', 'max:40'],
            'legal_nature' => ['nullable', 'string', 'max:60'],
            'economic_activity' => ['nullable', 'string', 'max:180'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'string', 'max:180'],
            'country_code' => ['required', 'string', 'size:2'],
            'state_region' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'base_currency_id' => ['nullable', 'exists:currencies,id'],
            'plan_id' => ['nullable', 'exists:plans,id'],
            'timezone' => ['required', 'string', 'max:60'],
            'status' => ['required', Rule::in(['active', 'trial', 'suspended', 'inactive'])],
        ], [
            'code.required' => 'El código es obligatorio.',
            'code.unique' => 'Ya existe una empresa con este código.',
            'legal_name.required' => 'La razón social es obligatoria.',
            'trade_name.required' => 'El nombre comercial es obligatorio.',
            'email.email' => 'Ingresa un correo válido.',
        ]);

        $validated['code'] = mb_strtoupper(trim($validated['code']));
        $validated['country_code'] = mb_strtoupper(trim($validated['country_code']));

        $company = $this->companyId !== null
            ? Company::query()->findOrFail($this->companyId)
            : null;

        $saved = $action->execute($user, $validated, $company);

        $this->show = false;

        $message = $this->companyId !== null
            ? "Empresa \"{$saved->trade_name}\" actualizada correctamente."
            : "Empresa \"{$saved->trade_name}\" creada con su Casa Matriz, módulos núcleo y roles base.";

        $this->dispatch('company-saved', message: $message);
    }

    private function resetForm(): void
    {
        $this->companyId = null;
        $this->code = '';
        $this->legal_name = '';
        $this->trade_name = '';
        $this->tax_id_type = 'NIT';
        $this->tax_id = null;
        $this->legal_nature = null;
        $this->economic_activity = null;
        $this->email = null;
        $this->phone = null;
        $this->website = null;
        $this->country_code = 'BO';
        $this->state_region = null;
        $this->city = null;
        $this->address = null;
        $this->base_currency_id = null;
        $this->plan_id = null;
        $this->timezone = 'America/La_Paz';
        $this->status = 'active';
    }
};
?>

<x-ui.modal
    name="company-form"
    wire:model="show"
    maxWidth="2xl"
    :title="$companyId ? 'Editar empresa' : 'Nueva empresa'"
    :subtitle="$companyId ? 'Actualiza los datos fiscales, de contacto y configuración general.' : 'Al crearla se generará automáticamente su Casa Matriz, módulos núcleo y roles base.'"
>
    <form id="company-form" wire:submit="save" class="space-y-6">
        {{-- Identificación --}}
        <div>
            <h3 class="mb-3 text-xs font-semibold uppercase tracking-wider text-ink-muted">Identificación</h3>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-6">
                <div class="sm:col-span-2">
                    <label for="company_code" class="mb-1 block text-xs font-medium text-ink">Código *</label>
                    <input id="company_code" type="text" wire:model="code" placeholder="COMP-002"
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                    @error('code') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
                </div>

                <div class="sm:col-span-2">
                    <label for="company_status" class="mb-1 block text-xs font-medium text-ink">Estado *</label>
                    <select id="company_status" wire:model="status"
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                        <option value="active">Activa</option>
                        <option value="trial">Prueba</option>
                        <option value="suspended">Suspendida</option>
                        <option value="inactive">Inactiva</option>
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label for="company_plan" class="mb-1 block text-xs font-medium text-ink">Plan</label>
                    <select id="company_plan" wire:model="plan_id"
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                        <option value="">Sin plan asignado</option>
                        @foreach ($this->plans as $plan)
                            <option value="{{ $plan->id }}">{{ $plan->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-3">
                    <label for="company_trade_name" class="mb-1 block text-xs font-medium text-ink">Nombre comercial *</label>
                    <input id="company_trade_name" type="text" wire:model="trade_name" placeholder="Mi Empresa"
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                    @error('trade_name') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
                </div>

                <div class="sm:col-span-3">
                    <label for="company_legal_name" class="mb-1 block text-xs font-medium text-ink">Razón social *</label>
                    <input id="company_legal_name" type="text" wire:model="legal_name" placeholder="Mi Empresa S.R.L."
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                    @error('legal_name') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        {{-- Datos fiscales y moneda --}}
        <div class="border-t border-border-subtle pt-5">
            <h3 class="mb-3 text-xs font-semibold uppercase tracking-wider text-ink-muted">Datos fiscales y moneda</h3>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-6">
                <div class="sm:col-span-2">
                    <label for="company_tax_id_type" class="mb-1 block text-xs font-medium text-ink">Tipo doc. fiscal</label>
                    <select id="company_tax_id_type" wire:model="tax_id_type"
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                        <option value="NIT">NIT</option>
                        <option value="RUC">RUC</option>
                        <option value="RFC">RFC</option>
                        <option value="CUIT">CUIT</option>
                        <option value="EIN">EIN</option>
                        <option value="OTRO">Otro</option>
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label for="company_tax_id" class="mb-1 block text-xs font-medium text-ink">Número fiscal</label>
                    <input id="company_tax_id" type="text" wire:model="tax_id" placeholder="Opcional"
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                </div>

                <div class="sm:col-span-2">
                    <label for="company_currency" class="mb-1 block text-xs font-medium text-ink">Moneda base</label>
                    <select id="company_currency" wire:model="base_currency_id"
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                        @foreach ($this->currencies as $currency)
                            <option value="{{ $currency->id }}">{{ $currency->code }} — {{ $currency->name }} ({{ $currency->symbol }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-3">
                    <label for="company_legal_nature" class="mb-1 block text-xs font-medium text-ink">Naturaleza jurídica</label>
                    <input id="company_legal_nature" type="text" wire:model="legal_nature" placeholder="Emprendimiento, Unipersonal, S.R.L., S.A."
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                </div>

                <div class="sm:col-span-3">
                    <label for="company_activity" class="mb-1 block text-xs font-medium text-ink">Actividad económica</label>
                    <input id="company_activity" type="text" wire:model="economic_activity" placeholder="Comercio, servicios, etc."
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                </div>
            </div>
        </div>

        {{-- Ubicación y contacto --}}
        <div class="border-t border-border-subtle pt-5">
            <h3 class="mb-3 text-xs font-semibold uppercase tracking-wider text-ink-muted">Ubicación y contacto</h3>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-6">
                <div class="sm:col-span-2">
                    <label for="company_country" class="mb-1 block text-xs font-medium text-ink">País (ISO)</label>
                    <input id="company_country" type="text" maxlength="2" wire:model="country_code" placeholder="BO"
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm uppercase text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                </div>

                <div class="sm:col-span-2">
                    <label for="company_state" class="mb-1 block text-xs font-medium text-ink">Departamento / Estado</label>
                    <input id="company_state" type="text" wire:model="state_region" placeholder="Ej. Santa Cruz"
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                </div>

                <div class="sm:col-span-2">
                    <label for="company_city" class="mb-1 block text-xs font-medium text-ink">Ciudad</label>
                    <input id="company_city" type="text" wire:model="city" placeholder="Ej. Santa Cruz de la Sierra"
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                </div>

                <div class="sm:col-span-4">
                    <label for="company_address" class="mb-1 block text-xs font-medium text-ink">Dirección</label>
                    <input id="company_address" type="text" wire:model="address" placeholder="Calle, avenida, número"
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                </div>

                <div class="sm:col-span-2">
                    <label for="company_timezone" class="mb-1 block text-xs font-medium text-ink">Zona horaria</label>
                    <input id="company_timezone" type="text" wire:model="timezone"
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                </div>

                <div class="sm:col-span-3">
                    <label for="company_email" class="mb-1 block text-xs font-medium text-ink">Correo corporativo</label>
                    <input id="company_email" type="email" wire:model="email" placeholder="contacto@empresa.com"
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                    @error('email') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
                </div>

                <div class="sm:col-span-3">
                    <label for="company_phone" class="mb-1 block text-xs font-medium text-ink">Teléfono</label>
                    <input id="company_phone" type="text" wire:model="phone" placeholder="+591 ..."
                        class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                </div>
            </div>
        </div>
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="company-form" variant="primary" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">{{ $companyId ? 'Guardar cambios' : 'Crear empresa' }}</span>
            <span wire:loading wire:target="save">Guardando...</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
