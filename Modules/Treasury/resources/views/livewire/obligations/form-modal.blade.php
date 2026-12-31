<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;
use Modules\Treasury\Application\Actions\SaveObligationAction;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\FinancialObligation;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryCategory;

new class extends Component
{
    public bool $show = false;

    public ?int $obligationId = null;

    public ?int $currency_id = null;

    public ?int $category_id = null;

    public string $creditor_name = '';

    public string $title = '';

    public string $obligation_type = 'bank_loan';

    public ?string $total_amount = null;

    public string $installment_amount = '';

    public ?string $due_day = null;

    public string $start_date = '';

    public ?string $end_date = null;

    public string $status = 'active';

    public ?string $notes = null;

    #[Computed]
    public function currencies(): Collection
    {
        return Currency::query()->where('is_active', true)->orderByDesc('is_base')->get(['id', 'code', 'symbol']);
    }

    #[Computed]
    public function expenseCategories(): Collection
    {
        return TreasuryCategory::query()->where('type', 'expense')->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']);
    }

    #[On('open-obligation-modal')]
    public function open(?int $obligationId = null): void
    {
        $this->resetValidation();
        $this->resetForm();

        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.obligations.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400);

        if ($obligationId !== null) {
            $obligation = FinancialObligation::query()->findOrFail($obligationId);
            $this->obligationId = $obligation->id;
            $this->currency_id = $obligation->currency_id;
            $this->category_id = $obligation->category_id;
            $this->creditor_name = $obligation->creditor_name;
            $this->title = $obligation->title;
            $this->obligation_type = $obligation->obligation_type;
            $this->total_amount = $obligation->total_amount !== null ? (string) $obligation->total_amount : null;
            $this->installment_amount = (string) $obligation->installment_amount;
            $this->due_day = $obligation->due_day !== null ? (string) $obligation->due_day : null;
            $this->start_date = $obligation->start_date?->format('Y-m-d') ?? now()->toDateString();
            $this->end_date = $obligation->end_date?->format('Y-m-d');
            $this->status = $obligation->status;
            $this->notes = $obligation->notes;
        } else {
            $this->currency_id = $company->base_currency_id ?? Currency::query()->where('is_base', true)->value('id');
            $this->category_id = TreasuryCategory::query()
                ->where('type', 'expense')
                ->where('is_active', true)
                ->orderByRaw("CASE WHEN code = 'EGR-BANCO' THEN 0 ELSE 1 END")
                ->value('id');
            $this->start_date = now()->toDateString();
        }

        $this->show = true;
    }

    public function save(SaveObligationAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.obligations.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400);

        $validated = $this->validate([
            'currency_id' => ['required', 'exists:currencies,id'],
            'category_id' => ['required', 'integer'],
            'creditor_name' => ['required', 'string', 'max:150'],
            'title' => ['required', 'string', 'max:150'],
            'obligation_type' => ['required', Rule::in(['bank_loan', 'recurring_expense', 'debt', 'other'])],
            'total_amount' => ['nullable', 'numeric', 'gt:0'],
            'installment_amount' => ['required', 'numeric', 'gt:0'],
            'due_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date'],
            'status' => ['required', Rule::in(['active', 'paid', 'paused'])],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'creditor_name.required' => 'Indica el banco, proveedor o acreedor.',
            'title.required' => 'Indica el concepto de la obligación.',
            'installment_amount.gt' => 'La cuota mensual debe ser mayor a cero.',
        ]);

        $obligation = $this->obligationId !== null ? FinancialObligation::query()->findOrFail($this->obligationId) : null;
        $saved = $action->execute($user, $company, $validated, $obligation);

        $this->show = false;
        $this->dispatch('obligation-saved', message: "Obligación \"{$saved->title}\" guardada correctamente.");
    }

    private function resetForm(): void
    {
        $this->obligationId = null;
        $this->currency_id = null;
        $this->category_id = null;
        $this->creditor_name = '';
        $this->title = '';
        $this->obligation_type = 'bank_loan';
        $this->total_amount = null;
        $this->installment_amount = '';
        $this->due_day = null;
        $this->start_date = now()->toDateString();
        $this->end_date = null;
        $this->status = 'active';
        $this->notes = null;
    }
};
?>

<x-ui.modal
    name="obligation-form"
    wire:model="show"
    maxWidth="lg"
    :title="$obligationId ? 'Editar obligación' : 'Nueva obligación / pago programado'"
    subtitle="Registra cuotas bancarias, alquileres o gastos fijos mensuales."
>
    <form id="obligation-form" wire:submit="save" class="space-y-4">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="ob_title" class="mb-1 block text-xs font-medium text-ink">Concepto *</label>
                <input id="ob_title" type="text" wire:model="title" placeholder="Ej. Préstamo capital de trabajo"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('title') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="ob_creditor" class="mb-1 block text-xs font-medium text-ink">Banco / Acreedor *</label>
                <input id="ob_creditor" type="text" wire:model="creditor_name" placeholder="Ej. Banco Unión"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('creditor_name') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="ob_type" class="mb-1 block text-xs font-medium text-ink">Tipo *</label>
                <select id="ob_type" wire:model="obligation_type"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="bank_loan">Préstamo bancario</option>
                    <option value="recurring_expense">Gasto recurrente</option>
                    <option value="debt">Deuda / Pagaré</option>
                    <option value="other">Otro</option>
                </select>
            </div>
            <div>
                <label for="ob_category" class="mb-1 block text-xs font-medium text-ink">Categoría de egreso *</label>
                <select id="ob_category" wire:model="category_id"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    @foreach ($this->expenseCategories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="ob_currency" class="mb-1 block text-xs font-medium text-ink">Moneda *</label>
                <select id="ob_currency" wire:model="currency_id"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    @foreach ($this->currencies as $currency)
                        <option value="{{ $currency->id }}">{{ $currency->code }} ({{ $currency->symbol }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="ob_installment" class="mb-1 block text-xs font-medium text-ink">Cuota mensual *</label>
                <input id="ob_installment" type="number" step="0.01" min="0.01" wire:model="installment_amount"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('installment_amount') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="ob_total" class="mb-1 block text-xs font-medium text-ink">Deuda total (opcional)</label>
                <input id="ob_total" type="number" step="0.01" min="0.01" wire:model="total_amount" placeholder="Si aplica"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="ob_due_day" class="mb-1 block text-xs font-medium text-ink">Día venc. (1-31)</label>
                <input id="ob_due_day" type="number" min="1" max="31" wire:model="due_day" placeholder="Ej. 15"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
            <div>
                <label for="ob_start" class="mb-1 block text-xs font-medium text-ink">Inicio *</label>
                <input id="ob_start" type="date" wire:model="start_date"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            </div>
            <div>
                <label for="ob_status" class="mb-1 block text-xs font-medium text-ink">Estado</label>
                <select id="ob_status" wire:model="status"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="active">Activa</option>
                    <option value="paused">Pausada</option>
                    <option value="paid">Pagada</option>
                </select>
            </div>
        </div>
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="obligation-form" variant="primary" wire:loading.attr="disabled" wire:target="save">
            Guardar obligación
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
