<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Treasury\Application\Actions\RecordObligationPaymentAction;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\FinancialObligation;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryAccount;

new class extends Component
{
    public bool $show = false;

    public ?int $obligationId = null;

    public string $obligationLabel = '';

    public ?int $account_id = null;

    public string $payment_date = '';

    public string $period_label = '';

    public string $amount = '';

    public string $payment_method = 'transfer';

    public ?string $reference = null;

    #[Computed]
    public function accounts(): Collection
    {
        return TreasuryAccount::query()
            ->with('currency:id,symbol')
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    #[On('open-obligation-payment-modal')]
    public function open(int $obligationId): void
    {
        $this->resetValidation();
        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.obligations.manage'), 403);

        $obligation = FinancialObligation::query()->findOrFail($obligationId);
        $this->obligationId = $obligation->id;
        $this->obligationLabel = $obligation->title.' — '.$obligation->creditor_name;
        $this->account_id = TreasuryAccount::query()->where('is_active', true)->orderByDesc('is_default')->value('id');
        $this->payment_date = now()->toDateString();
        $this->period_label = now()->format('Y-m');
        $this->amount = number_format((float) $obligation->installment_amount, 2, '.', '');
        $this->payment_method = 'transfer';
        $this->reference = null;

        $this->show = true;
    }

    public function save(RecordObligationPaymentAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.obligations.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400);

        $validated = $this->validate([
            'account_id' => ['required', 'integer'],
            'payment_date' => ['required', 'date'],
            'period_label' => ['nullable', 'string', 'max:20'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', Rule::in(['cash', 'transfer', 'qr', 'card', 'check', 'other'])],
            'reference' => ['nullable', 'string', 'max:80'],
        ], [
            'account_id.required' => 'Selecciona la cuenta desde donde se paga.',
            'amount.gt' => 'El monto debe ser mayor a cero.',
        ]);

        $obligation = FinancialObligation::query()->findOrFail((int) $this->obligationId);
        $action->execute($user, $company, $obligation, $validated);

        $this->show = false;
        $this->dispatch('obligation-saved', message: 'Pago registrado y descontado automáticamente del flujo de caja.');
    }
};
?>

<x-ui.modal
    name="obligation-payment"
    wire:model="show"
    maxWidth="md"
    title="Registrar pago de obligación"
    subtitle="Genera automáticamente un egreso en Tesorería vinculado a la cuenta elegida."
>
    <form id="obligation-payment-form" wire:submit="save" class="space-y-4">
        <div class="rounded-lg border border-border-subtle bg-canvas/50 px-3.5 py-2.5 text-xs font-semibold text-ink">
            {{ $obligationLabel }}
        </div>

        <div>
            <label for="op_account" class="mb-1 block text-xs font-medium text-ink">Cuenta de origen *</label>
            <select id="op_account" wire:model="account_id"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                @foreach ($this->accounts as $account)
                    <option value="{{ $account->id }}">{{ $account->name }} ({{ $account->currency?->symbol ?? 'Bs' }})</option>
                @endforeach
            </select>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="op_date" class="mb-1 block text-xs font-medium text-ink">Fecha de pago *</label>
                <input id="op_date" type="date" wire:model="payment_date"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
            <div>
                <label for="op_period" class="mb-1 block text-xs font-medium text-ink">Mes / Período</label>
                <input id="op_period" type="month" wire:model="period_label"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="op_amount" class="mb-1 block text-xs font-medium text-ink">Monto *</label>
                <input id="op_amount" type="number" step="0.01" min="0.01" wire:model="amount"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('amount') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="op_method" class="mb-1 block text-xs font-medium text-ink">Medio de pago *</label>
                <select id="op_method" wire:model="payment_method"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="transfer">Transferencia</option>
                    <option value="cash">Efectivo</option>
                    <option value="qr">QR</option>
                    <option value="card">Tarjeta</option>
                    <option value="check">Cheque</option>
                </select>
            </div>
        </div>

        <div>
            <label for="op_ref" class="mb-1 block text-xs font-medium text-ink">Comprobante / Nro. operación</label>
            <input id="op_ref" type="text" wire:model="reference" placeholder="Opcional"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
        </div>
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="obligation-payment-form" variant="primary" wire:loading.attr="disabled" wire:target="save">
            Registrar pago
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
