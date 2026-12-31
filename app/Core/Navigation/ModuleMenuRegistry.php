<?php

declare(strict_types=1);

namespace App\Core\Navigation;

use App\Core\Modules\ModuleAccessService;
use Illuminate\Support\Facades\Auth;

final class ModuleMenuRegistry
{
    public function __construct(
        private readonly ModuleAccessService $moduleAccess,
    ) {}

    /**
     * Devuelve la estructura de navegación del sidebar agrupada por módulo activo
     * y filtrada por permisos del usuario.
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
        $enabledCodes = $this->moduleAccess->enabledModuleCodes();
        $user = Auth::user();

        $sections = [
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
        ];

        // Módulo: Tesorería
        if (in_array('treasury', $enabledCodes, true)) {
            $treasuryItems = [];

            if ($user?->can('treasury.movements.view')) {
                $treasuryItems[] = [
                    'key' => 'treasury.movements',
                    'label' => 'Flujo de caja',
                    'route' => route('treasury.movements.index'),
                    'icon' => 'arrow-left-right',
                    'active' => request()->routeIs('treasury.movements.*'),
                    'enabled' => true,
                ];
            }

            if ($user?->can('treasury.contributions.view')) {
                $treasuryItems[] = [
                    'key' => 'treasury.contributions',
                    'label' => 'Aportes de socios',
                    'route' => route('treasury.contributions.index'),
                    'icon' => 'hand-coins',
                    'active' => request()->routeIs('treasury.contributions.*'),
                    'enabled' => true,
                ];
            }

            if ($user?->can('treasury.obligations.view')) {
                $treasuryItems[] = [
                    'key' => 'treasury.obligations',
                    'label' => 'Obligaciones y pagos',
                    'route' => route('treasury.obligations.index'),
                    'icon' => 'landmark',
                    'active' => request()->routeIs('treasury.obligations.*'),
                    'enabled' => true,
                ];
            }

            if ($user?->can('treasury.accounts.view')) {
                $treasuryItems[] = [
                    'key' => 'treasury.accounts',
                    'label' => 'Cuentas y categorías',
                    'route' => route('treasury.accounts.index'),
                    'icon' => 'wallet',
                    'active' => request()->routeIs('treasury.accounts.*'),
                    'enabled' => true,
                ];
            }

            if ($treasuryItems !== []) {
                $sections[] = [
                    'label' => 'Tesorería',
                    'items' => $treasuryItems,
                ];
            }
        }

        // Módulo: Organización
        if (in_array('organization', $enabledCodes, true)) {
            $orgItems = [];

            if ($user?->can('organization.companies.view')) {
                $orgItems[] = [
                    'key' => 'organization.companies',
                    'label' => 'Empresas',
                    'route' => route('organization.companies.index'),
                    'icon' => 'building',
                    'active' => request()->routeIs('organization.companies.*'),
                    'enabled' => true,
                ];
            }

            if ($user?->can('organization.branches.view')) {
                $orgItems[] = [
                    'key' => 'organization.branches',
                    'label' => 'Sucursales',
                    'route' => route('organization.branches.index'),
                    'icon' => 'map-pin',
                    'active' => request()->routeIs('organization.branches.*'),
                    'enabled' => true,
                ];
            }

            if ($user?->can('organization.partners.view')) {
                $orgItems[] = [
                    'key' => 'organization.partners',
                    'label' => 'Socios',
                    'route' => route('organization.partners.index'),
                    'icon' => 'handshake',
                    'active' => request()->routeIs('organization.partners.*'),
                    'enabled' => true,
                ];
            }

            if ($orgItems !== []) {
                $sections[] = [
                    'label' => 'Organización',
                    'items' => $orgItems,
                ];
            }
        }

        // Módulo: Control de acceso
        if (in_array('access_control', $enabledCodes, true)) {
            $accessItems = [];

            if ($user?->can('access_control.people.view')) {
                $accessItems[] = [
                    'key' => 'access_control.people',
                    'label' => 'Personas',
                    'route' => route('access_control.people.index'),
                    'icon' => 'users',
                    'active' => request()->routeIs('access_control.people.*'),
                    'enabled' => true,
                ];
            }

            if ($user?->can('access_control.users.view')) {
                $accessItems[] = [
                    'key' => 'access_control.users',
                    'label' => 'Usuarios',
                    'route' => route('access_control.users.index'),
                    'icon' => 'user-check',
                    'active' => request()->routeIs('access_control.users.*'),
                    'enabled' => true,
                ];
            }

            if ($user?->can('access_control.roles.view')) {
                $accessItems[] = [
                    'key' => 'access_control.roles',
                    'label' => 'Roles y permisos',
                    'route' => route('access_control.roles.index'),
                    'icon' => 'shield',
                    'active' => request()->routeIs('access_control.roles.*'),
                    'enabled' => true,
                ];
            }

            if ($accessItems !== []) {
                $sections[] = [
                    'label' => 'Control de acceso',
                    'items' => $accessItems,
                ];
            }
        }

        // Módulo: Configuración
        if (in_array('settings', $enabledCodes, true)) {
            $settingsItems = [];

            if ($user?->can('settings.modules.manage')) {
                $settingsItems[] = [
                    'key' => 'settings.modules',
                    'label' => 'Módulos',
                    'route' => route('settings.modules.index'),
                    'icon' => 'grid',
                    'active' => request()->routeIs('settings.modules.*'),
                    'enabled' => true,
                ];
            }

            if ($user?->can('settings.currencies.view')) {
                $settingsItems[] = [
                    'key' => 'settings.currencies',
                    'label' => 'Monedas',
                    'route' => route('settings.currencies.index'),
                    'icon' => 'coins',
                    'active' => request()->routeIs('settings.currencies.*'),
                    'enabled' => true,
                ];
            }

            if ($user?->can('settings.audit.view')) {
                $settingsItems[] = [
                    'key' => 'settings.audit',
                    'label' => 'Auditoría',
                    'route' => route('settings.audit.index'),
                    'icon' => 'history',
                    'active' => request()->routeIs('settings.audit.*'),
                    'enabled' => true,
                ];
            }

            if ($settingsItems !== []) {
                $sections[] = [
                    'label' => 'Configuración',
                    'items' => $settingsItems,
                ];
            }
        }

        return $sections;
    }
}
