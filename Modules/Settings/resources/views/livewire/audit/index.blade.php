<?php

use App\Core\Tenancy\CompanyContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\AuditLog;

new #[Layout('layouts::app')] #[Title('Auditoría')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $moduleFilter = '';

    public string $actionFilter = '';

    public bool $showDetail = false;

    /** @var array<string, mixed>|null */
    public ?array $selectedLog = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedModuleFilter(): void
    {
        $this->resetPage();
    }

    public function updatedActionFilter(): void
    {
        $this->resetPage();
    }

    public function inspectLog(int $logId): void
    {
        $company = $this->activeCompany;
        abort_if($company === null, 400);

        $log = AuditLog::query()
            ->with('user:id,name,email')
            ->where('company_id', $company->id)
            ->findOrFail($logId);

        $this->selectedLog = [
            'id' => $log->id,
            'module_code' => $log->module_code,
            'action' => $log->action,
            'user_name' => $log->user?->name ?? 'Sistema',
            'user_email' => $log->user?->email ?? '',
            'ip_address' => $log->ip_address ?? '—',
            'auditable_type' => $log->auditable_type ? class_basename($log->auditable_type) : '—',
            'auditable_id' => $log->auditable_id ?? '—',
            'created_at' => $log->created_at?->format('d/m/Y H:i:s') ?? '—',
            'old_values' => $log->old_values ? json_encode($log->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : null,
            'new_values' => $log->new_values ? json_encode($log->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : null,
        ];

        $this->showDetail = true;
    }

    #[Computed]
    public function activeCompany(): ?Company
    {
        return app(CompanyContext::class)->current();
    }

    #[Computed]
    public function logs(): LengthAwarePaginator
    {
        $company = $this->activeCompany;
        if ($company === null) {
            return AuditLog::query()->whereRaw('1 = 0')->paginate(15);
        }

        $query = AuditLog::query()
            ->with('user:id,name,email')
            ->where('company_id', $company->id);

        if ($this->moduleFilter !== '') {
            $query->where('module_code', $this->moduleFilter);
        }

        if ($this->actionFilter !== '') {
            $query->where('action', $this->actionFilter);
        }

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($q) use ($term): void {
                $q->where('ip_address', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term));
            });
        }

        return $query->orderByDesc('id')->paginate(15);
    }
};
?>

<div class="mx-auto max-w-6xl space-y-6">
    <x-ui.page-header
        title="Auditoría"
        :subtitle="$this->activeCompany ? 'Registro de eventos críticos y cambios realizados en ' . $this->activeCompany->trade_name . '.' : 'Selecciona una empresa activa para consultar su auditoría.'"
    />

    <section class="rounded-xl border border-border-subtle bg-surface">
        <div class="flex flex-col gap-3 border-b border-border-subtle p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="relative w-full sm:max-w-xs">
                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8" />
                    <path d="m21 21-4.3-4.3" />
                </svg>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Buscar por usuario o IP..."
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated py-2 pl-9 pr-3 text-sm text-ink placeholder:text-ink-muted/65 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                />
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <select wire:model.live="moduleFilter" aria-label="Filtrar por módulo"
                    class="rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="">Todos los módulos</option>
                    <option value="organization">Organización</option>
                    <option value="access_control">Control de acceso</option>
                    <option value="settings">Configuración</option>
                    <option value="treasury">Tesorería</option>
                </select>

                <select wire:model.live="actionFilter" aria-label="Filtrar por acción"
                    class="rounded-lg border border-border-strong bg-surface-elevated px-3 py-2 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <option value="">Todas las acciones</option>
                    <option value="created">Creación</option>
                    <option value="updated">Actualización</option>
                    <option value="deleted">Eliminación</option>
                    <option value="status_changed">Cambio de estado</option>
                    <option value="permission_changed">Cambio de permisos</option>
                    <option value="module_toggled">Módulo activado/suspendido</option>
                    <option value="plan_applied">Plan aplicado</option>
                    <option value="login">Inicio de sesión</option>
                </select>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border-subtle bg-canvas/50 text-xs font-semibold uppercase tracking-wider text-ink-muted">
                    <tr>
                        <th scope="col" class="px-5 py-3">Fecha</th>
                        <th scope="col" class="px-5 py-3">Usuario</th>
                        <th scope="col" class="px-5 py-3">Módulo</th>
                        <th scope="col" class="px-5 py-3">Acción</th>
                        <th scope="col" class="px-5 py-3">IP</th>
                        <th scope="col" class="px-5 py-3 text-right">Detalle</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @forelse ($this->logs as $log)
                        <tr class="hover:bg-canvas/30">
                            <td class="whitespace-nowrap px-5 py-3 text-xs text-ink-muted tabular-nums">
                                {{ $log->created_at?->format('d/m/Y H:i:s') }}
                            </td>
                            <td class="px-5 py-3">
                                <div class="text-sm font-medium text-ink">{{ $log->user?->name ?? 'Sistema' }}</div>
                                @if ($log->user?->email)
                                    <div class="text-xs text-ink-muted">{{ $log->user->email }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-xs text-ink-muted">
                                {{ $log->module_code }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3">
                                <x-ui.badge variant="neutral">{{ $log->action }}</x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-xs text-ink-muted tabular-nums">
                                {{ $log->ip_address ?: '—' }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                <x-ui.button variant="ghost" class="!px-2.5 !py-1.5 text-xs" wire:click="inspectLog({{ $log->id }})">
                                    Ver
                                </x-ui.button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-ui.empty-state
                                    title="Sin eventos registrados"
                                    description="Los cambios críticos de la empresa aparecerán aquí automáticamente."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->logs->hasPages())
            <div class="border-t border-border-subtle px-5 py-3">
                {{ $this->logs->links() }}
            </div>
        @endif
    </section>

    <x-ui.modal
        name="audit-detail"
        wire:model="showDetail"
        maxWidth="xl"
        title="Detalle del evento de auditoría"
        :subtitle="$selectedLog ? 'Evento #' . $selectedLog['id'] . ' — ' . $selectedLog['created_at'] : null"
    >
        @if ($selectedLog)
            <div class="space-y-4 text-sm">
                <div class="grid grid-cols-2 gap-3 rounded-lg border border-border-subtle bg-canvas/45 p-3.5 text-xs">
                    <div>
                        <span class="text-ink-muted">Usuario:</span>
                        <span class="ml-1 font-medium text-ink">{{ $selectedLog['user_name'] }}</span>
                    </div>
                    <div>
                        <span class="text-ink-muted">IP:</span>
                        <span class="ml-1 font-medium text-ink tabular-nums">{{ $selectedLog['ip_address'] }}</span>
                    </div>
                    <div>
                        <span class="text-ink-muted">Módulo:</span>
                        <span class="ml-1 font-medium text-ink">{{ $selectedLog['module_code'] }}</span>
                    </div>
                    <div>
                        <span class="text-ink-muted">Acción:</span>
                        <span class="ml-1 font-medium text-ink">{{ $selectedLog['action'] }}</span>
                    </div>
                    <div class="col-span-2">
                        <span class="text-ink-muted">Entidad:</span>
                        <span class="ml-1 font-medium text-ink">{{ $selectedLog['auditable_type'] }} #{{ $selectedLog['auditable_id'] }}</span>
                    </div>
                </div>

                @if ($selectedLog['old_values'])
                    <div>
                        <h3 class="mb-1.5 text-xs font-semibold uppercase tracking-wider text-ink-muted">Valores anteriores</h3>
                        <pre class="overflow-x-auto rounded-lg border border-border-subtle bg-surface-elevated p-3 text-xs text-ink">{{ $selectedLog['old_values'] }}</pre>
                    </div>
                @endif

                @if ($selectedLog['new_values'])
                    <div>
                        <h3 class="mb-1.5 text-xs font-semibold uppercase tracking-wider text-ink-muted">Valores nuevos</h3>
                        <pre class="overflow-x-auto rounded-lg border border-border-subtle bg-surface-elevated p-3 text-xs text-ink">{{ $selectedLog['new_values'] }}</pre>
                    </div>
                @endif
            </div>
        @endif

        <x-slot:footer>
            <x-ui.button variant="secondary" @click="open = false">Cerrar</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
