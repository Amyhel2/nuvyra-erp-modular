<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Modules\Models\Module;
use App\Core\Modules\Models\Plan;
use Illuminate\Database\Seeder;

class CoreModulesSeeder extends Seeder
{
    public function run(): void
    {
        $modules = [
            ['code' => 'organization', 'name' => 'Organización', 'description' => 'Empresas, sucursales y socios', 'icon' => 'building', 'group' => 'core', 'is_core' => true, 'sort_order' => 10, 'base_price' => 0],
            ['code' => 'access_control', 'name' => 'Control de acceso', 'description' => 'Personas, usuarios, roles y permisos', 'icon' => 'shield', 'group' => 'core', 'is_core' => true, 'sort_order' => 20, 'base_price' => 0],
            ['code' => 'settings', 'name' => 'Configuración', 'description' => 'Monedas, parámetros y auditoría', 'icon' => 'settings', 'group' => 'core', 'is_core' => true, 'sort_order' => 30, 'base_price' => 0],
            ['code' => 'treasury', 'name' => 'Tesorería', 'description' => 'Cuentas de caja/banco, flujo de caja y aportes', 'icon' => 'wallet', 'group' => 'finance', 'is_core' => false, 'sort_order' => 40, 'base_price' => 120],
            ['code' => 'accounting', 'name' => 'Contabilidad', 'description' => 'Plan de cuentas, asientos y estados financieros', 'icon' => 'book', 'group' => 'finance', 'is_core' => false, 'sort_order' => 50, 'base_price' => 180],
            ['code' => 'sales', 'name' => 'Ventas', 'description' => 'Cotizaciones, pedidos y facturación', 'icon' => 'receipt', 'group' => 'commercial', 'is_core' => false, 'sort_order' => 60, 'base_price' => 150],
            ['code' => 'purchasing', 'name' => 'Compras', 'description' => 'Proveedores y órdenes de compra', 'icon' => 'shopping-cart', 'group' => 'operations', 'is_core' => false, 'sort_order' => 70, 'base_price' => 140],
            ['code' => 'inventory', 'name' => 'Inventario', 'description' => 'Almacenes, kardex y transferencias', 'icon' => 'boxes', 'group' => 'operations', 'is_core' => false, 'sort_order' => 80, 'base_price' => 150],
            ['code' => 'catalog', 'name' => 'Catálogo', 'description' => 'Productos, servicios y listas de precios', 'icon' => 'tag', 'group' => 'commercial', 'is_core' => false, 'sort_order' => 90, 'base_price' => 90],
            ['code' => 'crm', 'name' => 'CRM', 'description' => 'Clientes, prospectos y oportunidades', 'icon' => 'users', 'group' => 'commercial', 'is_core' => false, 'sort_order' => 100, 'base_price' => 130],
            ['code' => 'pos', 'name' => 'Punto de venta', 'description' => 'Ventas rápidas y apertura/cierre de caja', 'icon' => 'store', 'group' => 'commercial', 'is_core' => false, 'sort_order' => 110, 'base_price' => 140],
            ['code' => 'manufacturing', 'name' => 'Producción', 'description' => 'Recetas, órdenes y costos de manufactura', 'icon' => 'factory', 'group' => 'operations', 'is_core' => false, 'sort_order' => 120, 'base_price' => 200],
            ['code' => 'hr', 'name' => 'Recursos humanos', 'description' => 'Empleados, asistencia y nómina', 'icon' => 'id-card', 'group' => 'operations', 'is_core' => false, 'sort_order' => 130, 'base_price' => 160],
            ['code' => 'projects', 'name' => 'Proyectos', 'description' => 'Tareas, presupuestos y seguimiento', 'icon' => 'folder', 'group' => 'operations', 'is_core' => false, 'sort_order' => 140, 'base_price' => 120],
            ['code' => 'analytics', 'name' => 'Analítica', 'description' => 'Indicadores gerenciales y reportes', 'icon' => 'chart', 'group' => 'finance', 'is_core' => false, 'sort_order' => 150, 'base_price' => 150],
        ];

        $modulesByCode = [];
        foreach ($modules as $data) {
            $modulesByCode[$data['code']] = Module::query()->updateOrCreate(
                ['code' => $data['code']],
                array_merge($data, ['is_active' => true]),
            );
        }

        $plans = [
            [
                'code' => 'inicial',
                'name' => 'Inicial',
                'description' => 'Ideal para emprendimientos y pequeñas empresas que controlan caja y aportes.',
                'monthly_price' => 150,
                'annual_price' => 1500,
                'currency_code' => 'BOB',
                'max_users' => 5,
                'max_companies' => 1,
                'max_branches' => 1,
                'modules' => ['organization', 'access_control', 'settings', 'treasury'],
            ],
            [
                'code' => 'pyme',
                'name' => 'PyME',
                'description' => 'Operación comercial y control de inventarios con tesorería integrada.',
                'monthly_price' => 390,
                'annual_price' => 3900,
                'currency_code' => 'BOB',
                'max_users' => 20,
                'max_companies' => 2,
                'max_branches' => 5,
                'modules' => ['organization', 'access_control', 'settings', 'treasury', 'sales', 'purchasing', 'inventory', 'catalog'],
            ],
            [
                'code' => 'empresarial',
                'name' => 'Empresarial',
                'description' => 'Acceso completo a todos los módulos del ERP sin límite de usuarios.',
                'monthly_price' => 890,
                'annual_price' => 8900,
                'currency_code' => 'BOB',
                'max_users' => null,
                'max_companies' => 10,
                'max_branches' => 50,
                'modules' => array_keys($modulesByCode),
            ],
        ];

        foreach ($plans as $planData) {
            $moduleCodes = $planData['modules'];
            unset($planData['modules']);

            $plan = Plan::query()->updateOrCreate(
                ['code' => $planData['code']],
                array_merge($planData, ['is_active' => true]),
            );

            $moduleIds = collect($moduleCodes)
                ->map(fn (string $code) => $modulesByCode[$code]->id)
                ->all();

            $plan->modules()->sync($moduleIds);
        }
    }
}
