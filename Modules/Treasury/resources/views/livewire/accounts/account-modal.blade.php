<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;
use Modules\Treasury\Application\Actions\SaveAccountAction;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryAccount;

new class extends Component
{
    public bool $show = false;

    public ?int $accountId = null;

    public ?int $currency_id = null;

    public string $code = '';

    public string $name = '';

    public string $account_type = 'cash';

    public ?string $bank_name = null;

    public ?string $account_number = null;

    public string $opening_balance = '0.00';

    public bool $is_default = false;

    public bool $is_active = true;

    #[Computed]
    public function currencies(): Collection
    {
        return Currency::query()->where('is_active', true)->orderByDesc('is_base')->orderBy('code')->get(['id', 'code', 'symbol', 'name']);
    }

    #[On('open-account-modal')]
    public function open(?int $accountId = null): void
    {
        $this->resetValidation();
        $this->resetForm();

        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.accounts.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400);

        if ($accountId !== null) {
            $account = TreasuryAccount::query()->findOrFail($accountId);
            $this->accountId = $account->id;
            $this->currency_id = $account->currency_id;
            $this->code = $account->code;
            $this->name = $account->name;
            $this->account_type = $account->account_type;
            $this->bank_name = $account->bank_name;
            $this->account_number = $account->account_number;
            $this->opening_balance = (string) $account->opening_balance;
            $this->is_default = (bool) $account->is_default;
            $this->is_active = (bool) $account->is_active;
        } else {
            $this->currency_id = $company->base_currency_id ?? Currency::query()->where('is_base', true)->value('id');
        }

        $this->show = true;
    }

    public function save(SaveAccountAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.accounts.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400);

        $validated = $this->validate([
            'currency_id' => ['required', 'exists:currencies,id'],
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('treasury_accounts', 'code')
                    ->where('company_id', $company->id)
                    ->ignore($this->accountId),
            ],
            'name' => ['required', 'string', 'max:120'],
            'account_type' => ['required', Rule::in(['cash', 'bank', 'digital_wallet'])],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'account_number' => ['nullable', 'string', 'max:60'],
            'opening_balance' => ['required', 'numeric', 'min:0'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
        ], [
            'code.required' => 'El código es obligatorio.',
            'code.unique' => 'Ya existe una cuenta con este código en la empresa.',
            'name.required' => 'El nombre de la cuenta es obligatorio.',
        ]);

        $account = $this->accountId !== null ? TreasuryAccount::query()->findOrFail($this->accountId) : null;
        $saved = $action->execute($user, $company, $validated, $account);

        $this->show = false;
        $this->dispatch('treasury-config-saved', message: "Cuenta \"{$saved->name}\" guardada correctamente.");
    }

    private function resetForm(): void
    {
        $this->accountId = null;
        $this->currency_id = null;
        $this->code = '';
        $this->name = '';
        $this->account_type = 'cash';
        $this->bank_name = null;
        $this->account_number = null;
        $this->opening_balance = '0.00';
        $this->is_default = false;
        $this->is_active = true;
    }
};
?>

<x-ui.modal
    name="account-form"
    wire:model="show"
    maxWidth="lg"
    :title="$accountId ? 'Editar cuenta financiera' : 'Nueva cuenta financiera'"
    subtitle="El saldo actual se calcula siempre a partir del saldo inicial más los movimientos confirmados."
>
    <form id="account-form" wire:submit="save" class="space-y-4">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="acc_code" class="mb-1 block text-xs font-medium text-ink">Código *</label>
                <input id="acc_code" type="text" wire:model="code" placeholder="BCO-02"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('code') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-2">
                <label for="acc_name" class="mb-1 block text-xs font-medium text-ink">Nombre *</label>
                <input id="acc_name" type="text" wire:model="name" placeholder="Ej. Banco Unión Bs"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('name') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="acc_type" class="mb-1 block text-xs font-medium text-ink">Tipo *</label>
                <select id="acc_type" wire:model="account_type"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="cash">Caja / Efectivo</option>
                    <option value="bank">Banco</option>
                    <option value="digital_wallet">Billetera digital</option>
                </select>
            </div>
            <div>
                <label for="acc_currency" class="mb-1 block text-xs font-medium text-ink">Moneda *</label>
                <select id="acc_currency" wire:model="currency_id"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    @foreach ($this->currencies as $currency)
                        <option value="{{ $currency->id }}">{{ $currency->code }} ({{ $currency->symbol }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="acc_opening" class="mb-1 block text-xs font-medium text-ink">Saldo inicial</label>
                <input id="acc_opening" type="number" step="0.01" min="0" wire:model="opening_balance"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="acc_bank" class="mb-1 block text-xs font-medium text-ink">Entidad / Banco</label>
                <input id="acc_bank" type="text" wire:model="bank_name" placeholder="Opcional"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
            <div>
                <label for="acc_number" class="mb-1 block text-xs font-medium text-ink">Nro. de cuenta</label>
                <input id="acc_number" type="text" wire:model="account_number" placeholder="Opcional"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
        </div>

        <div class="space-y-2 border-t border-border-subtle pt-4">
            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                <input type="checkbox" wire:model="is_default" class="h-4 w-4 rounded border-border-strong text-primary focus:ring-primary/30" />
                <span>Establecer como cuenta predeterminada</span>
            </label>
            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-border-strong text-primary focus:ring-primary/30" />
                <span>Cuenta activa</span>
            </label>
        </div>
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="account-form" variant="primary" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">Guardar cuenta</span>
            <span wire:loading wire:target="save">Guardando...</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
