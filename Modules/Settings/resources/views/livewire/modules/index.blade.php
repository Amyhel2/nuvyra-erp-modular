<?php

use App\Core\Modules\Models\CompanyModule;
use App\Core\Modules\Models\Module;
use App\Core\Modules\Models\Plan;
use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Settings\Application\Actions\ApplyPlanModulesAction;
use Modules\Settings\Application\Actions\ToggleCompanyModuleAction;

new #[Layout('layouts::app')] #[Title('Módulos por empresa')] class extends Component
{
    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        $this->feedbackMessage = session('settings_feedback');
    }

    public function toggleModule(int $moduleId, ToggleCompanyModuleAction $action): void
    {
        $actor = auth()->user();
        abort_if($actor === null || ! $actor->can('settings.modules.manage'), 403);

        $company = $this->activeCompany;
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        $this->errorMessage = null;

        try {
            $module = Module::query()->findOrFail($moduleId);
            $pivot = $action->execute($actor, $company, $module);
            $stateText = $pivot->status === 'active' ? 'activado' : 'suspendido';

            session()->flash('settings_feedback', "Módulo \"{$module->name}\" {$stateText} para {$company->trade_name}.");
            $this->redirect(route('settings.modules.index'), navigate: false);
        } catch (ValidationException $e) {
            $this->errorMessage = $e->validator->errors()->first();
        }
    }

    public function applyPlan(int $planId, ApplyPlanModulesAction $action): void
    {
        $actor = auth()->user();
        abort_if($actor === null || ! $actor->can('settings.modules.manage'), 403);

        $company = $this->activeCompany;
        abort_if($company === null, 400, 'No hay una empresa activa seleccionada.');

        $plan = Plan::query()->where('is_active', true)->findOrFail($planId);
        $action->execute($actor, $company, $plan);

        session()->flash('settings_feedback', "Plan \"{$plan->name}\" aplicado correctamente a {$company->trade_name}.");
        $this->redirect(route('settings.modules.index'), navigate: false);
    }

    #[Computed]
    public function activeCompany(): ?Company
    {
        return app(CompanyContext::class)->current()?->fresh(['plan']);
    }

    #[Computed]
    public function plans(): Collection
    {
        return Plan::query()
            ->where('is_active', true)
            ->withCount('modules')
            ->orderBy('monthly_price')
            ->get();
    }

    /**
     * @return list<array{group: string, label: string, modules: list<array{id: int, code: string, name: string, description: ?string, is_core: bool, base_price: ?string, status: string, source: ?string, active: bool}>}>
     */
    #[Computed]
    public function groupedModules(): array
    {
        $company = $this->activeCompany;
        if ($company === null) {
            return [];
        }

        $pivots = CompanyModule::query()
            ->where('company_id', $company->id)
            ->get()
            ->keyBy('module_id');

        $groupLabels = [
            'core' => 'Núcleo obligatorio',
            'finance' => 'Finanzas y contabilidad',
            'commercial' => 'Comercial y ventas',
            'operations' => 'Operaciones',
        ];

        $modules = Module::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $groups = [];
        foreach ($groupLabels as $groupKey => $groupLabel) {
            $items = $modules->where('group', $groupKey)->values();
            if ($items->isEmpty()) {
                continue;
            }

            $groups[] = [
                'group' => $groupKey,
                'label' => $groupLabel,
                'modules' => $items->map(function (Module $module) use ($pivots): array {
                    /** @var CompanyModule|null $pivot */
                    $pivot = $pivots->get($module->id);
                    $isActive = $pivot !== null
                        && $pivot->status === 'active'
                        && ($pivot->expires_at === null || $pivot->expires_at->isFuture());

                    return [
                        'id' => $module->id,
                        'code' => $module->code,
                        'name' => $module->name,
                        'description' => $module->description,
                        'is_core' => (bool) $module->is_core,
                        'base_price' => $module->base_price !== null ? number_format((float) $module->base_price, 2) : null,
                        'status' => $pivot?->status ?? 'disabled',
                        'source' => $pivot?->source,
                        'active' => $isActive,
                    ];
                })->all(),
            ];
        }

        return $groups;
    }
};
?>

<div class="mx-auto max-w-6xl space-y-6">
    <x-ui.page-header
        title="Módulos por empresa"
        :subtitle="$this->activeCompany ? 'Habilita o suspende módulos exclusivamente para ' . $this->activeCompany->trade_name . ' (' . $this->activeCompany->code . ').' : 'Selecciona una empresa activa para configurar sus módulos.'"
    />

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

    {{-- Planes comerciales --}}
    @if ($this->activeCompany && $this->plans->isNotEmpty())
        <section class="rounded-xl border border-border-subtle bg-surface p-5">
            <div class="mb-4 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-ink">Planes comerciales</h2>
                    <p class="text-xs text-ink-muted">
                        Aplica un plan para activar de una vez su conjunto de módulos en la empresa actual.
                    </p>
                </div>
                <span class="text-xs text-ink-muted">
                    Plan actual:
                    <strong class="text-ink">{{ $this->activeCompany->plan?->name ?? 'Sin plan' }}</strong>
                </span>
            </div>

            <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                @foreach ($this->plans as $plan)
                    @php $isCurrentPlan = $this->activeCompany->plan_id === $plan->id; @endphp
                    <div class="flex flex-col justify-between rounded-lg border {{ $isCurrentPlan ? 'border-primary bg-primary-soft/35' : 'border-border-subtle bg-surface-elevated' }} p-4">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="text-sm font-semibold text-ink">{{ $plan->name }}</h3>
                                @if ($isCurrentPlan)
                                    <x-ui.badge variant="primary">Actual</x-ui.badge>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-ink-muted">{{ $plan->description }}</p>
                            <div class="mt-3 flex items-baseline gap-1 tabular-nums">
                                <span class="text-lg font-semibold text-ink">{{ $plan->currency_code }} {{ number_format((float) $plan->monthly_price, 2) }}</span>
                                <span class="text-xs text-ink-muted">/ mes</span>
                            </div>
                            <p class="mt-1 text-[11px] text-ink-muted tabular-nums">
                                {{ $plan->modules_count }} módulos incluidos
                            </p>
                        </div>

                        <div class="mt-4">
                            <x-ui.button
                                :variant="$isCurrentPlan ? 'secondary' : 'primary'"
                                class="w-full !py-2 text-xs"
                                wire:click="applyPlan({{ $plan->id }})"
                                wire:confirm="¿Aplicar el plan {{ $plan->name }} a {{ $this->activeCompany->trade_name }}? Los módulos opcionales fuera de este plan se suspenderán."
                            >
                                {{ $isCurrentPlan ? 'Reaplicar plan' : 'Aplicar plan' }}
                            </x-ui.button>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Catálogo de módulos por categoría --}}
    @foreach ($this->groupedModules as $group)
        <section class="rounded-xl border border-border-subtle bg-surface">
            <div class="border-b border-border-subtle bg-canvas/45 px-5 py-3">
                <h2 class="text-xs font-semibold uppercase tracking-wider text-ink-muted">{{ $group['label'] }}</h2>
            </div>

            <div class="divide-y divide-border-subtle">
                @foreach ($group['modules'] as $module)
                    @php
                        $sourceLabel = match ($module['source']) {
                            'core' => 'Núcleo',
                            'plan' => 'Plan',
                            'addon' => 'Adicional',
                            'trial' => 'Prueba',
                            default => 'No asignado',
                        };
                    @endphp
                    <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between hover:bg-canvas/25">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-medium text-ink">{{ $module['name'] }}</span>
                                <span class="text-[11px] text-ink-muted">{{ $module['code'] }}</span>
                                @if ($module['is_core'])
                                    <x-ui.badge variant="primary">Obligatorio</x-ui.badge>
                                @elseif ($module['active'])
                                    <x-ui.badge variant="success">Activo &middot; {{ $sourceLabel }}</x-ui.badge>
                                @else
                                    <x-ui.badge variant="neutral">Desactivado</x-ui.badge>
                                @endif
                            </div>
                            @if ($module['description'])
                                <p class="mt-0.5 text-xs text-ink-muted">{{ $module['description'] }}</p>
                            @endif
                        </div>

                        <div class="flex shrink-0 items-center gap-4">
                            @if (! $module['is_core'] && $module['base_price'] !== null)
                                <span class="text-xs font-medium text-ink-muted tabular-nums">
                                    Ref. Bs {{ $module['base_price'] }}/mes
                                </span>
                            @endif

                            @if ($module['is_core'])
                                <span class="inline-flex h-8 items-center rounded-lg border border-border-subtle bg-canvas/70 px-3 text-xs font-medium text-ink-muted">
                                    Siempre activo
                                </span>
                            @else
                                <x-ui.button
                                    :variant="$module['active'] ? 'secondary' : 'primary'"
                                    class="!px-3.5 !py-1.5 text-xs"
                                    wire:click="toggleModule({{ $module['id'] }})"
                                >
                                    {{ $module['active'] ? 'Desactivar' : 'Activar' }}
                                </x-ui.button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
