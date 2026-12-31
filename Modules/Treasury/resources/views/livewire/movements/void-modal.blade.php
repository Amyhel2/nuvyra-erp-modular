<?php

use App\Core\Tenancy\CompanyContext;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Treasury\Application\Actions\VoidCashMovementAction;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CashMovement;

new class extends Component
{
    public bool $show = false;

    public ?int $movementId = null;

    public string $movementSummary = '';

    public string $void_reason = '';

    #[On('open-void-movement-modal')]
    public function open(int $movementId): void
    {
        $this->resetValidation();
        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.movements.void'), 403);

        $movement = CashMovement::query()->findOrFail($movementId);
        $this->movementId = $movement->id;
        $this->movementSummary = $movement->description.' ('.number_format((float) $movement->amount, 2).')';
        $this->void_reason = '';
        $this->show = true;
    }

    public function confirmVoid(VoidCashMovementAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.movements.void'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400);

        $this->validate([
            'void_reason' => ['required', 'string', 'min:5', 'max:255'],
        ], [
            'void_reason.required' => 'Indica el motivo de la anulación.',
            'void_reason.min' => 'El motivo debe tener al menos 5 caracteres.',
        ]);

        $movement = CashMovement::query()->findOrFail((int) $this->movementId);
        $action->execute($user, $company, $movement, $this->void_reason);

        $this->show = false;
        $this->dispatch('movement-saved', message: 'Movimiento anulado y saldos actualizados correctamente.');
    }
};
?>

<x-ui.modal
    name="void-movement"
    wire:model="show"
    maxWidth="md"
    title="Anular movimiento"
    subtitle="La anulación queda registrada en auditoría y revierte aportes o pagos vinculados."
>
    <form id="void-movement-form" wire:submit="confirmVoid" class="space-y-4">
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-[#734D00]">
            Se anulará: <strong>{{ $movementSummary }}</strong>
        </div>

        <div>
            <label for="void_reason" class="mb-1 block text-xs font-medium text-ink">Motivo de anulación *</label>
            <textarea id="void_reason" rows="3" wire:model="void_reason" placeholder="Ej. Registro duplicado o error de monto"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"></textarea>
            @error('void_reason') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
        </div>
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="void-movement-form" variant="primary" class="!bg-error !border-error hover:opacity-90" wire:loading.attr="disabled" wire:target="confirmVoid">
            Confirmar anulación
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
