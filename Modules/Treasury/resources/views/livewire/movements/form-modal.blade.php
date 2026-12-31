<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Treasury\Application\Actions\RecordCashMovementAction;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryAccount;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryCategory;

new class extends Component
{
    public bool $show = false;

    public string $type = 'expense';

    public ?int $account_id = null;

    public ?int $category_id = null;

    public string $movement_date = '';

    public string $amount = '';

    public string $payment_method = 'cash';

    public ?string $reference = null;

    public string $description = '';

    #[Computed]
    public function accounts(): Collection
    {
        return TreasuryAccount::query()
            ->with('currency:id,code,symbol')
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function categories(): Collection
    {
        return TreasuryCategory::query()
            ->where('is_active', true)
            ->where('type', $this->type)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    #[On('open-movement-modal')]
    public function open(string $type = 'expense'): void
    {
        $this->resetValidation();
        $this->resetForm();

        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.movements.create'), 403);

        $this->type = in_array($type, ['income', 'expense'], true) ? $type : 'expense';
        $this->movement_date = now()->toDateString();
        $this->account_id = TreasuryAccount::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->value('id');
        $this->category_id = TreasuryCategory::query()
            ->where('is_active', true)
            ->where('type', $this->type)
            ->orderBy('code')
            ->value('id');

        $this->show = true;
    }

    public function save(RecordCashMovementAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.movements.create'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400);

        $validated = $this->validate([
            'type' => ['required', Rule::in(['income', 'expense'])],
            'account_id' => ['required', 'integer'],
            'category_id' => ['required', 'integer'],
            'movement_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', Rule::in(['cash', 'transfer', 'qr', 'card', 'check', 'other'])],
            'reference' => ['nullable', 'string', 'max:80'],
            'description' => ['required', 'string', 'max:255'],
        ], [
            'account_id.required' => 'Selecciona la cuenta de caja o banco.',
            'category_id.required' => 'Selecciona una categoría.',
            'amount.required' => 'Ingresa el monto.',
            'amount.gt' => 'El monto debe ser mayor a cero.',
            'description.required' => 'Describe brevemente el movimiento.',
        ]);

        $action->execute($user, $company, $validated);

        $this->show = false;
        $label = $this->type === 'income' ? 'Ingreso' : 'Egreso / gasto';
        $this->dispatch('movement-saved', message: "{$label} registrado correctamente en flujo de caja.");
    }

    private function resetForm(): void
    {
        $this->account_id = null;
        $this->category_id = null;
        $this->movement_date = now()->toDateString();
        $this->amount = '';
        $this->payment_method = 'cash';
        $this->reference = null;
        $this->description = '';
    }
};
?>

<x-ui.modal
    name="movement-form"
    wire:model="show"
    maxWidth="lg"
    :title="$type === 'income' ? 'Registrar ingreso' : 'Registrar egreso / gasto'"
    subtitle="El movimiento actualiza automáticamente el saldo derivado de la cuenta seleccionada."
>
    <form id="movement-form" wire:submit="save" class="space-y-4">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="mov_account" class="mb-1 block text-xs font-medium text-ink">Cuenta *</label>
                <select id="mov_account" wire:model="account_id"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    @foreach ($this->accounts as $account)
                        <option value="{{ $account->id }}">{{ $account->name }} ({{ $account->currency?->symbol ?? 'Bs' }})</option>
                    @endforeach
                </select>
                @error('account_id') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="mov_category" class="mb-1 block text-xs font-medium text-ink">Categoría *</label>
                <select id="mov_category" wire:model="category_id"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    @foreach ($this->categories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </select>
                @error('category_id') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="mov_date" class="mb-1 block text-xs font-medium text-ink">Fecha *</label>
                <input id="mov_date" type="date" wire:model="movement_date"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('movement_date') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="mov_amount" class="mb-1 block text-xs font-medium text-ink">Monto *</label>
                <input id="mov_amount" type="number" step="0.01" min="0.01" wire:model="amount" placeholder="0.00"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('amount') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="mov_method" class="mb-1 block text-xs font-medium text-ink">Medio de pago *</label>
                <select id="mov_method" wire:model="payment_method"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="cash">Efectivo</option>
                    <option value="transfer">Transferencia</option>
                    <option value="qr">QR</option>
                    <option value="card">Tarjeta</option>
                    <option value="check">Cheque</option>
                    <option value="other">Otro</option>
                </select>
            </div>
        </div>

        <div>
            <label for="mov_description" class="mb-1 block text-xs font-medium text-ink">Concepto / Descripción *</label>
            <input id="mov_description" type="text" wire:model="description" placeholder="Ej. Pago energía eléctrica mes actual"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            @error('description') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="mov_reference" class="mb-1 block text-xs font-medium text-ink">Nro. comprobante / Referencia</label>
            <input id="mov_reference" type="text" wire:model="reference" placeholder="Opcional (ej. recibo, transferencia)"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
        </div>
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="movement-form" variant="primary" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">{{ $type === 'income' ? 'Registrar ingreso' : 'Registrar egreso' }}</span>
            <span wire:loading wire:target="save">Guardando...</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
