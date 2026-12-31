<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Treasury\Application\Actions\SaveCategoryAction;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryCategory;

new class extends Component
{
    public bool $show = false;

    public ?int $categoryId = null;

    public string $code = '';

    public string $name = '';

    public string $type = 'expense';

    public bool $isSystem = false;

    public bool $is_active = true;

    #[On('open-category-modal')]
    public function open(?int $categoryId = null): void
    {
        $this->resetValidation();
        $this->resetForm();

        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.categories.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400);

        if ($categoryId !== null) {
            $category = TreasuryCategory::query()->findOrFail($categoryId);
            $this->categoryId = $category->id;
            $this->code = $category->code;
            $this->name = $category->name;
            $this->type = $category->type;
            $this->isSystem = (bool) $category->is_system;
            $this->is_active = (bool) $category->is_active;
        }

        $this->show = true;
    }

    public function save(SaveCategoryAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null || ! $user->can('treasury.categories.manage'), 403);

        $company = app(CompanyContext::class)->current();
        abort_if($company === null, 400);

        $validated = $this->validate([
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('treasury_categories', 'code')
                    ->where('company_id', $company->id)
                    ->ignore($this->categoryId),
            ],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(['income', 'expense'])],
            'is_active' => ['boolean'],
        ], [
            'code.required' => 'El código es obligatorio.',
            'code.unique' => 'Ya existe una categoría con este código en la empresa.',
            'name.required' => 'El nombre es obligatorio.',
        ]);

        $category = $this->categoryId !== null ? TreasuryCategory::query()->findOrFail($this->categoryId) : null;
        $saved = $action->execute($user, $company, $validated, $category);

        $this->show = false;
        $this->dispatch('treasury-config-saved', message: "Categoría \"{$saved->name}\" guardada correctamente.");
    }

    private function resetForm(): void
    {
        $this->categoryId = null;
        $this->code = '';
        $this->name = '';
        $this->type = 'expense';
        $this->isSystem = false;
        $this->is_active = true;
    }
};
?>

<x-ui.modal
    name="category-form"
    wire:model="show"
    maxWidth="md"
    :title="$categoryId ? 'Editar categoría' : 'Nueva categoría'"
    subtitle="Clasifica los ingresos y egresos para analizar mejor el flujo de caja."
>
    <form id="category-form" wire:submit="save" class="space-y-4">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="cat_code" class="mb-1 block text-xs font-medium text-ink">Código *</label>
                <input id="cat_code" type="text" wire:model="code" @disabled($isSystem) placeholder="EGR-TRANSP"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink disabled:bg-canvas/70 disabled:text-ink-muted focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                @error('code') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="cat_type" class="mb-1 block text-xs font-medium text-ink">Tipo *</label>
                <select id="cat_type" wire:model="type" @disabled($isSystem)
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink disabled:bg-canvas/70 disabled:text-ink-muted focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="expense">Egreso / Gasto</option>
                    <option value="income">Ingreso</option>
                </select>
            </div>
        </div>

        <div>
            <label for="cat_name" class="mb-1 block text-xs font-medium text-ink">Nombre *</label>
            <input id="cat_name" type="text" wire:model="name" placeholder="Ej. Transporte y envíos"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
            @error('name') <p class="mt-1 text-xs text-error">{{ $message }}</p> @enderror
        </div>

        @unless ($isSystem)
            <div class="border-t border-border-subtle pt-4">
                <label class="flex cursor-pointer items-center gap-2.5 text-sm text-ink">
                    <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-border-strong text-primary focus:ring-primary/30" />
                    <span>Categoría activa</span>
                </label>
            </div>
        @endunless
    </form>

    <x-slot:footer>
        <x-ui.button variant="secondary" @click="open = false">Cancelar</x-ui.button>
        <x-ui.button type="submit" form="category-form" variant="primary" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">Guardar categoría</span>
            <span wire:loading wire:target="save">Guardando...</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.modal>
