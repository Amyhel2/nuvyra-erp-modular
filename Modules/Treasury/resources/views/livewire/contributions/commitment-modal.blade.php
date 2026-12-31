<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Partner;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;
use Modules\Treasury\Application\Actions\SaveCapitalCommitmentAction;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CapitalCommitment;

new class extends Component
{
    public bool $show = false;

    public ?int $commitmentId = null;

    public ?int $partner_id = null;

    public ?int $currency_id = null;

    public string $title = '';

    public string $target_amount = '';

    public ?string $installment_amount = null;

    public string $frequency = 'monthly';

    public string $start_date = '';

    public ?string $due_date = null;

    public ?string $notes = null;

    #[Computed]
    public function partners(): Collection
    {
        return Partner::query()
            ->with('person:id,first_name,last_name')
            ->where('is_active', true)
            ->orderBy('code')
            ->get();
    }

    #[Computed]
    public function currencies(): Collection
    {
        return Currency::query()->where('is_active', true)->orderByDesc('is_base')->get(['id', 'code', 'symbol']);
    }

    #[On('open-commitment-modal')]
    public function open(?int $commitmentId = null): void
    {
        $this->resetValidation();
        $this->resetForm();

        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.contributions.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400);

        if ($commitmentId !== null) {
            $commitment = CapitalCommitment::query()->findOrFail($commitmentId);
            $this->commitmentId = $commitment->id;
            $this->partner_id = $commitment->partner_id;
            $this->currency_id = $commitment->currency_id;
            $this->title = $commitment->title;
            $this->target_amount = (string) $commitment->target_amount;
            $this->installment_amount = $commitment->installment_amount !== null ? (string) $commitment->installment_amount : null;
            $this->frequency = $commitment->frequency;
            $this->start_date = $commitment->start_date?->format('Y-m-d') ?? now()->toDateString();
            $this->due_date = $commitment->due_date?->format('Y-m-d');
            $this->notes = $commitment->notes;
        } else {
            $this->currency_id = $company->base_currency_id ?? Currency::query()->where('is_base', true)->value('id');
            $this->start_date = now()->toDateString();
        }

        $this->show = true;
    }

    public function save(SaveCapitalCommitmentAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.contributions.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400);

        $validated = $this->validate([
            'partner_id' => ['required', 'integer'],
            'currency_id' => ['required', 'exists:currencies,id'],
            'title' => ['required', 'string', 'max:150'],
            'target_amount' => ['required', 'numeric', 'gt:0'],
            'installment_amount' => ['nullable', 'numeric', 'gt:0'],
            'frequency' => ['required', Rule::in(['monthly', 'biweekly', 'one_time', 'custom'])],
            'start_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'partner_id.required' => 'Selecciona un socio.',
            'title.required' => 'Indica el concepto del compromiso.',
            'target_amount.gt' => 'El monto total debe ser mayor a cero.',
        ]);

        $commitment = $this->commitmentId !== null ? CapitalCommitment::query()->findOrFail($this->commitmentId) : null;
        $saved = $action->execute($user, $company, $validated, $commitment);

        $this->show = false;
        $this->dispatch('contribution-saved', message: "Compromiso \"{$saved->title}\" guardado correctamente.");
    }

    private function resetForm(): void
    {
        $this->commitmentId = null;
        $this->partner_id = null;
        $this->currency_id = null;
        $this->title = '';
        $this->target_amount = '';
        $this->installment_amount = null;
        $this->frequency = 'monthly';
        $this->start_date = now()->toDateString();
        $this->due_date = null;
        $this->notes = null;
    }
};
?>

<x-ui.modal
    name="commitment-form"
    wire:model="show"
    maxWidth="lg"
    :title="$commitmentId ? 'Editar compromiso de aporte' : 'Nuevo compromiso de aporte'"
    subtitle="Define cuánto acordó aportar el socio y su cuota referencial."
>
    <form id="commitment-form" wire:submit="save" class="space-y-4">
        <div>
            <label for="com_partner" class="mb-1 block text-xs font-medium text-ink">Socio *</label>
            <select id="com_partner" wire:model="partner_id"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                <option value="">Selecciona un socio...</option>
                @foreach ($this->partners as $partner)
                    <option value="{{ $partner->id }}">{{ $partner->person?->full_name }} ({{ $partner->code }})</option>
                @endforeach
            </select>
            @error('partner_id') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="com_title" class="mb-1 block text-xs font-medium text-ink">Concepto *</label>
            <input id="com_title" type="text" wire:model="title" placeholder="Ej. Aporte para cuota bancaria / Capital inicial"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            @error('title') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="com_currency" class="mb-1 block text-xs font-medium text-ink">Moneda *</label>
                <select id="com_currency" wire:model="currency_id"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    @foreach ($this->currencies as $currency)
                        <option value="{{ $currency->id }}">{{ $currency->code }} ({{ $currency->symbol }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="com_target" class="mb-1 block text-xs font-medium text-ink">Monto total *</label>
                <input id="com_target" type="number" step="0.01" min="0.01" wire:model="target_amount"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('target_amount') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="com_installment" class="mb-1 block text-xs font-medium text-ink">Cuota sugerida</label>
                <input id="com_installment" type="number" step="0.01" min="0.01" wire:model="installment_amount" placeholder="Opcional"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="com_freq" class="mb-1 block text-xs font-medium text-ink">Frecuencia *</label>
                <select id="com_freq" wire:model="frequency"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="monthly">Mensual</option>
                    <option value="biweekly">Quincenal</option>
                    <option value="one_time">Único</option>
                    <option value="custom">Personalizado</option>
                </select>
            </div>
            <div>
                <label for="com_start" class="mb-1 block text-xs font-medium text-ink">Fecha inicio *</label>
                <input id="com_start" type="date" wire:model="start_date"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
            <div>
                <label for="com_due" class="mb-1 block text-xs font-medium text-ink">Fecha límite</label>
                <input id="com_due" type="date" wire:model="due_date"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
        </div>

        <div>
            <label for="com_notes" class="mb-1 block text-xs font-medium text-ink">Notas</label>
            <input id="com_notes" type="text" wire:model="notes"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
        </div>
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="commitment-form" variant="primary" wire:loading.attr="disabled" wire:target="save">
            Guardar compromiso
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
