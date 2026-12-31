<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            // Organización
            ['name' => 'organization.companies.view', 'display_name' => 'Ver empresas', 'module_code' => 'organization', 'resource' => 'companies', 'action' => 'view'],
            ['name' => 'organization.companies.create', 'display_name' => 'Crear empresas', 'module_code' => 'organization', 'resource' => 'companies', 'action' => 'create'],
            ['name' => 'organization.companies.update', 'display_name' => 'Editar empresas', 'module_code' => 'organization', 'resource' => 'companies', 'action' => 'update'],
            ['name' => 'organization.branches.view', 'display_name' => 'Ver sucursales', 'module_code' => 'organization', 'resource' => 'branches', 'action' => 'view'],
            ['name' => 'organization.branches.manage', 'display_name' => 'Administrar sucursales', 'module_code' => 'organization', 'resource' => 'branches', 'action' => 'manage'],
            ['name' => 'organization.partners.view', 'display_name' => 'Ver socios', 'module_code' => 'organization', 'resource' => 'partners', 'action' => 'view'],
            ['name' => 'organization.partners.manage', 'display_name' => 'Administrar socios', 'module_code' => 'organization', 'resource' => 'partners', 'action' => 'manage'],

            // Control de acceso
            ['name' => 'access_control.people.view', 'display_name' => 'Ver personas', 'module_code' => 'access_control', 'resource' => 'people', 'action' => 'view'],
            ['name' => 'access_control.people.manage', 'display_name' => 'Administrar personas', 'module_code' => 'access_control', 'resource' => 'people', 'action' => 'manage'],
            ['name' => 'access_control.users.view', 'display_name' => 'Ver usuarios', 'module_code' => 'access_control', 'resource' => 'users', 'action' => 'view'],
            ['name' => 'access_control.users.create', 'display_name' => 'Crear usuarios', 'module_code' => 'access_control', 'resource' => 'users', 'action' => 'create'],
            ['name' => 'access_control.users.update', 'display_name' => 'Editar usuarios', 'module_code' => 'access_control', 'resource' => 'users', 'action' => 'update'],
            ['name' => 'access_control.roles.view', 'display_name' => 'Ver roles y permisos', 'module_code' => 'access_control', 'resource' => 'roles', 'action' => 'view'],
            ['name' => 'access_control.roles.manage', 'display_name' => 'Administrar roles y permisos', 'module_code' => 'access_control', 'resource' => 'roles', 'action' => 'manage'],

            // Configuración
            ['name' => 'settings.currencies.view', 'display_name' => 'Ver monedas', 'module_code' => 'settings', 'resource' => 'currencies', 'action' => 'view'],
            ['name' => 'settings.currencies.manage', 'display_name' => 'Administrar monedas', 'module_code' => 'settings', 'resource' => 'currencies', 'action' => 'manage'],
            ['name' => 'settings.parameters.manage', 'display_name' => 'Configurar parámetros', 'module_code' => 'settings', 'resource' => 'parameters', 'action' => 'manage'],
            ['name' => 'settings.modules.manage', 'display_name' => 'Activar o desactivar módulos', 'module_code' => 'settings', 'resource' => 'modules', 'action' => 'manage'],
            ['name' => 'settings.audit.view', 'display_name' => 'Ver auditoría', 'module_code' => 'settings', 'resource' => 'audit', 'action' => 'view'],

            // Tesorería (listo para la siguiente fase)
            ['name' => 'treasury.accounts.view', 'display_name' => 'Ver cuentas financieras', 'module_code' => 'treasury', 'resource' => 'accounts', 'action' => 'view'],
            ['name' => 'treasury.accounts.manage', 'display_name' => 'Administrar cuentas financieras', 'module_code' => 'treasury', 'resource' => 'accounts', 'action' => 'manage'],
            ['name' => 'treasury.categories.manage', 'display_name' => 'Administrar categorías de flujo', 'module_code' => 'treasury', 'resource' => 'categories', 'action' => 'manage'],
            ['name' => 'treasury.movements.view', 'display_name' => 'Ver movimientos de caja', 'module_code' => 'treasury', 'resource' => 'movements', 'action' => 'view'],
            ['name' => 'treasury.movements.create', 'display_name' => 'Registrar ingresos y egresos', 'module_code' => 'treasury', 'resource' => 'movements', 'action' => 'create'],
            ['name' => 'treasury.movements.void', 'display_name' => 'Anular movimientos de caja', 'module_code' => 'treasury', 'resource' => 'movements', 'action' => 'void'],
            ['name' => 'treasury.contributions.view', 'display_name' => 'Ver aportes de socios', 'module_code' => 'treasury', 'resource' => 'contributions', 'action' => 'view'],
            ['name' => 'treasury.contributions.manage', 'display_name' => 'Registrar aportes y compromisos', 'module_code' => 'treasury', 'resource' => 'contributions', 'action' => 'manage'],
            ['name' => 'treasury.obligations.view', 'display_name' => 'Ver obligaciones y pagos', 'module_code' => 'treasury', 'resource' => 'obligations', 'action' => 'view'],
            ['name' => 'treasury.obligations.manage', 'display_name' => 'Administrar obligaciones y pagos', 'module_code' => 'treasury', 'resource' => 'obligations', 'action' => 'manage'],
        ];

        foreach ($permissions as $permission) {
            Permission::query()->updateOrCreate(
                ['name' => $permission['name'], 'guard_name' => 'web'],
                $permission,
            );
        }
    }
}
