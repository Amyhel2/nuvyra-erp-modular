<?php

declare(strict_types=1);

namespace App\Core\Navigation;

final class ModuleMenuRegistry
{
    /**
     * Devuelve la estructura de navegación del sidebar agrupada por secciones.
     *
     * Preparado para filtrar dinámicamente por `tenant_modules` y permisos RBAC
     * en las siguientes fases de implementación.
     *
     * @return list<array{
     *     label: string,
     *     items: list<array{
     *         key: string,
     *         label: string,
     *         route: string|null,
     *         icon: string,
     *         active: bool,
     *         enabled: bool,
     *         badge?: string
     *     }>
     * }>
     */
    public function sections(): array
    {
        return [
            [
                'label' => 'General',
                'items' => [
                    [
                        'key' => 'dashboard',
                        'label' => 'Inicio',
                        'route' => route('dashboard'),
                        'icon' => 'home',
                        'active' => request()->routeIs('dashboard'),
                        'enabled' => true,
                    ],
                ],
            ],
            [
                'label' => 'Próximos módulos',
                'items' => [
                    [
                        'key' => 'organization',
                        'label' => 'Organización',
                        'route' => null,
                        'icon' => 'building',
                        'active' => false,
                        'enabled' => false,
                        'badge' => 'Próx.',
                    ],
                    [
                        'key' => 'access-control',
                        'label' => 'Acceso y roles',
                        'route' => null,
                        'icon' => 'shield',
                        'active' => false,
                        'enabled' => false,
                        'badge' => 'Próx.',
                    ],
                    [
                        'key' => 'treasury',
                        'label' => 'Tesorería',
                        'route' => null,
                        'icon' => 'wallet',
                        'active' => false,
                        'enabled' => false,
                        'badge' => 'Próx.',
                    ],
                    [
                        'key' => 'settings',
                        'label' => 'Configuración',
                        'route' => null,
                        'icon' => 'settings',
                        'active' => false,
                        'enabled' => false,
                        'badge' => 'Próx.',
                    ],
                ],
            ],
        ];
    }
}
