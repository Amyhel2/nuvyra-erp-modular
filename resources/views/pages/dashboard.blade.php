<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Inicio')] class extends Component
{
    /**
     * @return list<array{name: string, description: string, status: string}>
     */
    public function roadmap(): array
    {
        return [
            [
                'name' => 'Acceso y sesión',
                'description' => 'Autenticación segura, control de intentos y layout base del ERP.',
                'status' => 'Activo',
            ],
            [
                'name' => 'Organización y empresas',
                'description' => 'Empresas, datos fiscales (NIT), sucursales y selector de empresa activa.',
                'status' => 'Activo',
            ],
            [
                'name' => 'Control de acceso (RBAC)',
                'description' => 'Personas, usuarios, roles y matriz de permisos por módulo.',
                'status' => 'Activo',
            ],
            [
                'name' => 'Configuración y módulos',
                'description' => 'Monedas, planes, activación de módulos por empresa y auditoría.',
                'status' => 'Activo',
            ],
            [
                'name' => 'Tesorería',
                'description' => 'Socios, aportes comprometidos, cuentas de caja/banco, ingresos, egresos y pago al banco.',
                'status' => 'Activo',
            ],
        ];
    }
};
?>

<div class="mx-auto max-w-5xl space-y-6">
    {{-- Encabezado de bienvenida --}}
    <section class="rounded-xl border border-border-subtle bg-surface p-6 sm:p-8">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-ink-muted">
                    Panel principal
                </p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink">
                    Bienvenido, {{ auth()->user()->name }}
                </h1>
                <p class="mt-1.5 text-sm text-ink-muted">
                    Has iniciado sesión correctamente en {{ config('app.name', 'NUVYRA ERP') }}.
                    Este espacio reunirá los accesos y resúmenes de los módulos que habilites para cada empresa.
                </p>
            </div>

            <div class="shrink-0 rounded-lg border border-border-subtle bg-canvas/70 px-4 py-2.5 text-sm">
                <p class="text-xs text-ink-muted">Fecha actual</p>
                <p class="font-medium capitalize text-ink tabular-nums">
                    {{ now()->locale('es')->translatedFormat('l, d \d\e F \d\e Y') }}
                </p>
            </div>
        </div>
    </section>

    {{-- Estado de implementación del sistema --}}
    <section class="rounded-xl border border-border-subtle bg-surface">
        <div class="border-b border-border-subtle px-6 py-4">
            <h2 class="text-sm font-semibold text-ink">Estado base del sistema</h2>
            <p class="mt-0.5 text-xs text-ink-muted">
                Secuencia de implementación de los módulos fundamentales del ERP.
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border-subtle bg-canvas/50 text-xs font-semibold uppercase tracking-wider text-ink-muted">
                    <tr>
                        <th scope="col" class="px-6 py-3">Bloque</th>
                        <th scope="col" class="px-6 py-3">Alcance</th>
                        <th scope="col" class="px-6 py-3 text-right">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-subtle">
                    @foreach ($this->roadmap() as $step)
                        @php
                            $badgeClass = match ($step['status']) {
                                'Activo' => 'bg-emerald-50 text-success border-emerald-200',
                                'Siguiente' => 'bg-primary-soft text-primary border-border-strong/60',
                                default => 'bg-canvas/70 text-ink-muted border-border-subtle',
                            };
                        @endphp
                        <tr class="hover:bg-canvas/35">
                            <td class="whitespace-nowrap px-6 py-3.5 font-medium text-ink">
                                {{ $step['name'] }}
                            </td>
                            <td class="px-6 py-3.5 text-ink-muted">
                                {{ $step['description'] }}
                            </td>
                            <td class="whitespace-nowrap px-6 py-3.5 text-right">
                                <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-medium {{ $badgeClass }}">
                                    {{ $step['status'] }}
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
