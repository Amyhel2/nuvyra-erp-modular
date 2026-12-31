<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Settings\Application\Actions\SaveCurrencyAction;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;

new class extends Component
{
    public bool $show = false;

    public ?int $currencyId = null;

    public string $code = '';

    public string $name = '';

    public string $symbol = '';

    public int $decimal_places = 2;

    public string $thousands_separator = ',';

    public string $decimal_separator = '.';

    public string $exchange_rate = '1.000000';

    public bool $is_base = false;

    public bool $is_active = true;

    #[On('open-currency-modal')]
    public function open(?int $currencyId = null): void
    {
        $this->resetValidation();
        $this->resetForm();

        $actor = auth()->user();
        abort_if($actor === null || ! $actor->can('settings.currencies.manage'), 403);

        if ($currencyId !== null) {
            $currency = Currency::query()->findOrFail($currencyId);
            $this->currencyId = $currency->id;
            $this->code = $currency->code;
            $this->name = $currency->name;
            $this->symbol = $currency->symbol;
            $this->decimal_places = (int) $currency->decimal_places;
            $this->thousands_separator = $currency->thousands_separator;
            $this->decimal_separator = $currency->decimal_separator;
            $this->exchange_rate = (string) $currency->exchange_rate;
            $this->is_base = (bool) $currency->is_base;
            $this->is_active = (bool) $currency->is_active;
        }

        $this->show = true;
    }

    public function save(SaveCurrencyAction $action): void
    {
        $actor = auth()->user();
        abort_if($actor === null || ! $actor->can('settings.currencies.manage'), 403);

        $validated = $this->validate([
            'code' => ['required', 'string', 'size:3', 'alpha:ascii', Rule::unique('currencies', 'code')->ignore($this->currencyId)],
            'name' => ['required', 'string', 'max:80'],
            'symbol' => ['required', 'string', 'max:10'],
            'decimal_places' => ['required', 'integer', 'min:0', 'max:4'],
            'thousands_separator' => ['required', 'string', 'size:1'],
            'decimal_separator' => ['required', 'string', 'size:1'],
            'exchange_rate' => ['required', 'numeric', 'gt:0'],
            'is_base' => ['boolean'],
            'is_active' => ['boolean'],
        ], [
            'code.required' => 'El código ISO es obligatorio.',
            'code.size' => 'El código ISO debe tener exactamente 3 letras (ej. BOB, USD, PEN).',
            'code.unique' => 'Ya existe una moneda con este código.',
            'name.required' => 'El nombre es obligatorio.',
            'symbol.required' => 'El símbolo es obligatorio.',
            'exchange_rate.gt' => 'El tipo de cambio debe ser mayor a 0.',
        ]);

        $currency = $this->currencyId !== null
            ? Currency::query()->findOrFail($this->currencyId)
            : null;

        $saved = $action->execute($actor, $validated, $currency, app(CompanyContext::class)->id());

        $this->show = false;

        $message = $this->currencyId !== null
            ? "Moneda \"{$saved->code}\" actualizada correctamente."
            : "Moneda \"{$saved->code}\" registrada correctamente.";

        $this->dispatch('currency-saved', message: $message);
    }

    private function resetForm(): void
    {
        $this->currencyId = null;
        $this->code = '';
        $this->name = '';
        $this->symbol = '';
        $this->decimal_places = 2;
        $this->thousands_separator = ',';
        $this->decimal_separator = '.';
        $this->exchange_rate = '1.000000';
        $this->is_base = false;
        $this->is_active = true;
    }
};
?>

<x-ui.modal
    name="currency-form"
    wire:model="show"
    maxWidth="lg"
    :title="$currencyId ? 'Editar moneda' : 'Nueva moneda'"
    subtitle="Configura monedas disponibles para las empresas y operaciones financieras."
>
    <form id="currency-form" wire:submit="save" class="space-y-4">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="currency_code" class="mb-1 block text-xs font-medium text-ink">Código ISO *</label>
                <input id="currency_code" type="text" maxlength="3" wire:model="code" placeholder="PEN"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm uppercase text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('code') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="currency_name" class="mb-1 block text-xs font-medium text-ink">Nombre *</label>
                <input id="currency_name" type="text" wire:model="name" placeholder="Sol Peruano"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('name') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="currency_symbol" class="mb-1 block text-xs font-medium text-ink">Símbolo *</label>
                <input id="currency_symbol" type="text" wire:model="symbol" placeholder="S/"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('symbol') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="currency_decimals" class="mb-1 block text-xs font-medium text-ink">Decimales *</label>
                <input id="currency_decimals" type="number" min="0" max="4" wire:model="decimal_places"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>

            <div>
                <label for="currency_rate" class="mb-1 block text-xs font-medium text-ink">Tipo de cambio *</label>
                <input id="currency_rate" type="number" step="0.000001" min="0.000001" wire:model="exchange_rate"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('exchange_rate') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label for="currency_thousands" class="mb-1 block text-xs font-medium text-ink">Separador miles</label>
                <input id="currency_thousands" type="text" maxlength="1" wire:model="thousands_separator"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>

            <div>
                <label for="currency_decimal_sep" class="mb-1 block text-xs font-medium text-ink">Separador decimal</label>
                <input id="currency_decimal_sep" type="text" maxlength="1" wire:model="decimal_separator"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
        </div>

        <div class="space-y-2.5 border-t border-border-subtle pt-4">
            <label class="flex cursor-pointer items-start gap-2.5 text-sm text-ink">
                <input type="checkbox" wire:model="is_base" class="mt-0.5 h-4 w-4 rounded border-border-strong text-primary focus:ring-primary/30" />
                <span>
                    <span class="font-medium">Moneda base del sistema</span>
                    <span class="block text-xs text-ink-muted">Fija el tipo de cambio en 1.000000 y desmarca la moneda base anterior.</span>
                </span>
            </label>

            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-border-strong text-primary focus:ring-primary/30" />
                <span>Moneda activa</span>
            </label>
        </div>
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="currency-form" variant="primary" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">{{ $currencyId ? 'Guardar cambios' : 'Crear moneda' }}</span>
            <span wire:loading wire:target="save">Guardando...</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
