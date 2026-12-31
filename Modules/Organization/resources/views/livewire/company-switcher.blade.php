<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Modules\Organization\Application\Actions\SwitchActiveCompanyAction;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;

new class extends Component
{
    #[Computed]
    public function activeCompany(): ?Company
    {
        return app(CompanyContext::class)->current();
    }

    /**
     * @return Collection<int, Company>
     */
    #[Computed]
    public function availableCompanies(): Collection
    {
        $user = auth()->user();

        if ($user === null) {
            return collect();
        }

        if ($user->is_super_admin) {
            return Company::query()
                ->where('status', 'active')
                ->orderBy('trade_name')
                ->get(['id', 'code', 'trade_name', 'tax_id']);
        }

        return $user->companies()
            ->wherePivot('is_active', true)
            ->where('companies.status', 'active')
            ->orderBy('companies.trade_name')
            ->get(['companies.id', 'companies.code', 'companies.trade_name', 'companies.tax_id']);
    }

    public function switchCompany(int $companyId, SwitchActiveCompanyAction $action): void
    {
        $user = auth()->user();
        abort_if($user === null, 403);

        $action->execute($user, $companyId);

        $this->redirect(request()->header('Referer') ?: route('dashboard'), navigate: false);
    }
};
?>

<div class="relative" x-data="{ open: false }" @click.outside="open = false">
    @php
        $current = $this->activeCompany;
        $companies = $this->availableCompanies;
    @endphp

    <button
        type="button"
        @click="open = !open"
        class="inline-flex items-center gap-2 rounded-lg border border-border-subtle bg-canvas/60 px-2.5 py-1.5 text-xs font-medium text-ink transition-colors hover:border-border-strong hover:bg-primary-soft/60"
        :aria-expanded="open"
        aria-haspopup="listbox"
        title="Cambiar empresa activa"
    >
        <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $current ? 'bg-success' : 'bg-border-strong' }}" aria-hidden="true"></span>
        <span class="max-w-[140px] truncate sm:max-w-[190px]">
            {{ $current?->trade_name ?? 'Sin empresa activa' }}
        </span>
        @if ($current)
            <span class="hidden text-[10px] font-semibold text-ink-muted md:inline">{{ $current->code }}</span>
        @endif
        @if ($companies->count() > 1)
            <svg class="h-3.5 w-3.5 shrink-0 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m6 9 6 6 6-6" />
            </svg>
        @endif
    </button>

    @if ($companies->isNotEmpty())
        <div
            x-cloak
            x-show="open"
            x-transition
            role="listbox"
            class="absolute right-0 z-30 mt-2 w-72 rounded-xl border border-border-subtle bg-surface-elevated p-1.5 shadow-md"
        >
            <p class="px-2.5 py-1.5 text-[11px] font-semibold uppercase tracking-wider text-ink-muted">
                Empresas disponibles
            </p>
            <div class="max-h-64 space-y-0.5 overflow-y-auto">
                @foreach ($companies as $company)
                    @php $isCurrent = $current?->id === $company->id; @endphp
                    <button
                        type="button"
                        wire:click="switchCompany({{ $company->id }})"
                        @click="open = false"
                        role="option"
                        aria-selected="{{ $isCurrent ? 'true' : 'false' }}"
                        class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-left text-xs transition-colors {{ $isCurrent ? 'bg-primary-soft text-primary font-semibold' : 'text-ink hover:bg-canvas/70' }}"
                    >
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium">{{ $company->trade_name }}</p>
                            <p class="truncate text-[11px] text-ink-muted tabular-nums">
                                {{ $company->code }}@if($company->tax_id) &middot; {{ $company->tax_id }}@endif
                            </p>
                        </div>
                        @if ($isCurrent)
                            <svg class="h-4 w-4 shrink-0 text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="20 6 9 17 4 12" />
                            </svg>
                        @endif
                    </button>
                @endforeach
            </div>
        </div>
    @endif
</div>
