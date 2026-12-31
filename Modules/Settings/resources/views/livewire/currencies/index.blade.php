<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Settings\Application\Actions\ToggleCurrencyStatusAction;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;

new #[Layout('layouts::app')] #[Title('Monedas')] class extends Component
{
    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    #[On('currency-saved')]
    public function handleCurrencySaved(string $message): void
    {
        $this->errorMessage = null;
        $this->feedbackMessage = $message;
        unset($this->currencies);
    }

    public function toggleStatus(int $currencyId, ToggleCurrencyStatusAction $action): void
    {
        $actor = auth()->user();
        abort_if($actor === null || ! $actor->can('settings.currencies.manage'), 403);

        $this->feedbackMessage = null;
        $this->errorMessage = null;

        try {
            $currency = Currency::query()->findOrFail($currencyId);
            $updated = $action->execute($actor, $currency, app(CompanyContext::class)->id());
            $this->feedbackMessage = $updated->is_active
                ? "Moneda \"{$updated->code}\" activada."
                : "Moneda \"{$updated->code}\" desactivada.";
        } catch (ValidationException $e) {
            $this->errorMessage = $e->validator->errors()->first();
        }

        unset($this->currencies);
    }

    /**
     * @return Collection<int, Currency>
     */
    #[Computed]
    public function currencies(): Collection
    {
        return Currency::query()
            ->orderByDesc('is_base')
            ->orderBy('code')
            ->get();
    }
};
?>

<div class="mx-auto max-w-6xl space-y-6">
    <x-ui.page-header
        title="Monedas"
        subtitle="Catálogo de monedas y tipos de cambio referenciales para tus empresas."
    >
        <x-slot:actions>
            @can('settings.currencies.manage')
                <x-ui.button variant="primary" wire:click="$dispatch('open-currency-modal')">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 5v14" />
                        <path d="M5 12h14" />
                    </svg>
                    Nueva moneda
                </x-ui.button>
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
                        <th scope="col" class="px-5 py-3">Moneda</th>
                        <th scope="col" class="px-5 py-3 text-center">Símbolo</th>
                        <th scope="col" class="px-5 py-3 text-right">Tipo de cambio</th>
                        <th scope="col" class="px-5 py-3 text-center">Decimales</th>
                        <th scope="col" class="px-5 py-3">Estado</th>
                        <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @foreach ($this->currencies as $currency)
                        <tr class="hover:bg-canvas/30">
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold text-ink tabular-nums">{{ $currency->code }}</span>
                                    @if ($currency->is_base)
                                        <x-ui.badge variant="primary">Base</x-ui.badge>
                                    @endif
                                </div>
                                <div class="text-xs text-ink-muted">{{ $currency->name }}</div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-center font-medium text-ink">
                                {{ $currency->symbol }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right text-ink tabular-nums">
                                {{ number_format((float) $currency->exchange_rate, 6) }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-center text-ink-muted tabular-nums">
                                {{ $currency->decimal_places }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <x-ui.badge :variant="$currency->is_active ? 'success' : 'neutral'">
                                    {{ $currency->is_active ? 'Activa' : 'Inactiva' }}
                                </x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                @can('settings.currencies.manage')
                                    <div class="inline-flex items-center gap-1.5">
                                        <x-ui.button variant="ghost" class="!px-2.5 !py-1.5 text-xs" wire:click="$dispatch('open-currency-modal', { currencyId: {{ $currency->id }} })">
                                            Editar
                                        </x-ui.button>
                                        <x-ui.button variant="secondary" class="!px-2.5 !py-1.5 text-xs" wire:click="toggleStatus({{ $currency->id }})">
                                            {{ $currency->is_active ? 'Desactivar' : 'Activar' }}
                                        </x-ui.button>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <livewire:settings::currencies.form-modal />
</div>
