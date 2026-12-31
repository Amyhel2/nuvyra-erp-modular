<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Treasury\Application\Actions\RecordPartnerContributionAction;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CapitalCommitment;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CapitalContribution;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryAccount;

new class extends Component
{
    public bool $show = false;

    public ?int $commitmentId = null;

    public string $commitmentLabel = '';

    public string $remainingLabel = '';

    public ?int $account_id = null;

    public string $contribution_date = '';

    public string $period_label = '';

    public string $amount = '';

    public string $payment_method = 'transfer';

    public ?string $reference = null;

    public ?string $notes = null;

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

    #[On('open-contribution-payment-modal')]
    public function open(int $commitmentId): void
    {
        $this->resetValidation();
        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.contributions.manage'), 403);

        $commitment = CapitalCommitment::query()
            ->with(['partner.person', 'currency'])
            ->findOrFail($commitmentId);

        $paid = (float) CapitalContribution::withoutCompanyScope()
            ->where('commitment_id', $commitment->id)
            ->where('status', 'posted')
            ->sum('amount');
        $remaining = max(0, (float) $commitment->target_amount - $paid);
        $symbol = $commitment->currency?->symbol ?? 'Bs';

        $this->commitmentId = $commitment->id;
        $this->commitmentLabel = ($commitment->partner?->person?->full_name ?? '').' — '.$commitment->title;
        $this->remainingLabel = "{$symbol} ".number_format($remaining, 2);
        $this->account_id = TreasuryAccount::query()->where('is_active', true)->orderByDesc('is_default')->value('id');
        $this->contribution_date = now()->toDateString();
        $this->period_label = now()->format('Y-m');
        $suggested = $commitment->installment_amount !== null && $remaining > 0
            ? min((float) $commitment->installment_amount, $remaining)
            : $remaining;
        $this->amount = $suggested > 0 ? number_format($suggested, 2, '.', '') : '';
        $this->payment_method = 'transfer';
        $this->reference = null;
        $this->notes = null;

        $this->show = true;
    }

    public function save(RecordPartnerContributionAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.contributions.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400);

        $validated = $this->validate([
            'account_id' => ['required', 'integer'],
            'contribution_date' => ['required', 'date'],
            'period_label' => ['nullable', 'string', 'max:20'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', Rule::in(['cash', 'transfer', 'qr', 'card', 'check', 'other'])],
            'reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'account_id.required' => 'Selecciona la cuenta donde ingresa el dinero.',
            'amount.gt' => 'El monto debe ser mayor a cero.',
        ]);

        $commitment = CapitalCommitment::query()->with('partner.person')->findOrFail((int) $this->commitmentId);
        $action->execute($user, $company, $commitment, $validated);

        $this->show = false;
        $this->dispatch('contribution-saved', message: 'Aporte registrado y sumado automáticamente al flujo de caja.');
    }
};
?>

<x-ui.modal
    name="contribution-payment"
    wire:model="show"
    maxWidth="md"
    title="Registrar aporte de socio"
    subtitle="Se registrará automáticamente como ingreso en la cuenta de caja o banco elegida."
>
    <form id="contribution-payment-form" wire:submit="save" class="space-y-4">
        <div class="rounded-lg border border-border-subtle bg-canvas/50 px-3.5 py-2.5 text-xs">
            <div class="font-semibold text-ink">{{ $commitmentLabel }}</div>
            <div class="mt-0.5 text-ink-muted tabular-nums">Saldo pendiente: <strong class="text-ink">{{ $remainingLabel }}</strong></div>
        </div>

        <div>
            <label for="cp_account" class="mb-1 block text-xs font-medium text-ink">Cuenta receptora *</label>
            <select id="cp_account" wire:model="account_id"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                @foreach ($this->accounts as $account)
                    <option value="{{ $account->id }}">{{ $account->name }} ({{ $account->currency?->symbol ?? 'Bs' }})</option>
                @endforeach
            </select>
            @error('account_id') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="cp_date" class="mb-1 block text-xs font-medium text-ink">Fecha *</label>
                <input id="cp_date" type="date" wire:model="contribution_date"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
            <div>
                <label for="cp_period" class="mb-1 block text-xs font-medium text-ink">Mes / Período</label>
                <input id="cp_period" type="month" wire:model="period_label"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="cp_amount" class="mb-1 block text-xs font-medium text-ink">Monto *</label>
                <input id="cp_amount" type="number" step="0.01" min="0.01" wire:model="amount"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('amount') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="cp_method" class="mb-1 block text-xs font-medium text-ink">Medio de pago *</label>
                <select id="cp_method" wire:model="payment_method"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="transfer">Transferencia</option>
                    <option value="qr">QR</option>
                    <option value="cash">Efectivo</option>
                    <option value="card">Tarjeta</option>
                    <option value="check">Cheque</option>
                </select>
            </div>
        </div>

        <div>
            <label for="cp_ref" class="mb-1 block text-xs font-medium text-ink">Comprobante / Referencia</label>
            <input id="cp_ref" type="text" wire:model="reference" placeholder="Opcional"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
        </div>
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="contribution-payment-form" variant="primary" wire:loading.attr="disabled" wire:target="save">
            Registrar aporte
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
