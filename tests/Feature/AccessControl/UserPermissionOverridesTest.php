<?php

declare(strict_types=1);

namespace Tests\Feature\AccessControl;

use App\Core\Auth\UserPermissionOverrideService;
use App\Core\Navigation\ModuleMenuRegistry;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\AuditLog;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class UserPermissionOverridesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_grant_extra_permission_to_partner_viewer_is_scoped_to_company(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $companyA = Company::query()->where('code', 'COMP-001')->firstOrFail();
        $companyB = Company::query()->create([
            'code' => 'COMP-002',
            'legal_name' => 'Empresa B SRL',
            'trade_name' => 'Empresa B',
            'tax_id_type' => 'NIT',
            'country_code' => 'BO',
            'status' => 'active',
        ]);

        $socio = User::factory()->create([
            'name' => 'Socio Uno',
            'status' => 'active',
            'is_super_admin' => false,
            'default_company_id' => $companyA->id,
        ]);
        $socio->companies()->attach([$companyA->id, $companyB->id], ['is_active' => true]);

        $context = app(CompanyContext::class);
        $registrar = app(PermissionRegistrar::class);

        $context->set($companyA);
        $partnerRole = Role::query()->where('company_id', $companyA->id)->where('name', 'partner_viewer')->firstOrFail();
        $socio->assignRole($partnerRole);
        $registrar->forgetCachedPermissions();

        // Por defecto Socio NO puede registrar movimientos
        $this->assertFalse($socio->fresh()->can('treasury.movements.create'));

        // Como admin, concedemos + Extra solo a este Socio
        $this->actingAs($admin);
        Livewire::test('accesscontrol::users.permissions-modal')
            ->dispatch('open-user-permissions-modal', userId: $socio->id)
            ->call('setState', 'treasury.movements.create', 'grant')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('user-permissions-saved');

        // Ahora SÍ puede en Empresa A
        $context->set($companyA);
        $registrar->forgetCachedPermissions();
        $this->assertTrue($socio->fresh()->can('treasury.movements.create'));

        // Pero NO puede en Empresa B
        $context->set($companyB);
        $registrar->forgetCachedPermissions();
        $this->assertFalse($socio->fresh()->can('treasury.movements.create'));

        // Badge visible en listado de usuarios en Empresa A
        $context->set($companyA);
        $this->actingAs($admin);
        Livewire::test('accesscontrol::users.index')
            ->assertSee('+1 extra');
    }

    public function test_explicit_deny_overrides_company_admin_role_and_hides_menu_item(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();

        $subAdmin = User::factory()->create([
            'name' => 'Admin Sin Planes',
            'status' => 'active',
            'is_super_admin' => false,
            'default_company_id' => $company->id,
        ]);
        $subAdmin->companies()->attach($company->id, ['is_default' => true, 'is_active' => true]);

        $context = app(CompanyContext::class);
        $registrar = app(PermissionRegistrar::class);
        $context->set($company);

        $adminRole = Role::query()->where('company_id', $company->id)->where('name', 'company_admin')->firstOrFail();
        $subAdmin->assignRole($adminRole);
        $registrar->forgetCachedPermissions();

        // Por defecto SÍ puede acceder a /settings/modules
        $this->actingAs($subAdmin)->get(route('settings.modules.index'))->assertOk();

        // SuperAdmin le restringe settings.modules.manage (− Quitar)
        $this->actingAs($admin);
        Livewire::test('accesscontrol::users.permissions-modal')
            ->dispatch('open-user-permissions-modal', userId: $subAdmin->id)
            ->call('setState', 'settings.modules.manage', 'deny')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('user-permissions-saved');

        // Verificar auditoría registrada
        $this->assertTrue(
            AuditLog::query()
                ->where('company_id', $company->id)
                ->where('module_code', 'access_control')
                ->where('action', 'user_permissions_overridden')
                ->where('auditable_id', $subAdmin->id)
                ->exists(),
        );

        // Ahora el acceso directo a /settings/modules devuelve 403
        $registrar->forgetCachedPermissions();
        app(UserPermissionOverrideService::class)->clearCache($company->id, $subAdmin->id);

        $this->actingAs($subAdmin->fresh())
            ->get(route('settings.modules.index'))
            ->assertForbidden();

        // El menú lateral ya no muestra 'Módulos' para ese usuario
        $sections = app(ModuleMenuRegistry::class)->sections();
        $allLabels = collect($sections)->flatMap(fn ($s) => collect($s['items'])->pluck('label'))->all();
        $this->assertNotContains('Módulos', $allLabels);

        // Pero sí sigue teniendo otros permisos de su rol admin
        $this->assertTrue($subAdmin->fresh()->can('settings.currencies.view'));

        // Restablecer todo a heredado devuelve el permiso
        $this->actingAs($admin);
        Livewire::test('accesscontrol::users.permissions-modal')
            ->dispatch('open-user-permissions-modal', userId: $subAdmin->id)
            ->call('resetAllToInherited')
            ->call('save')
            ->assertHasNoErrors();

        $registrar->forgetCachedPermissions();
        app(UserPermissionOverrideService::class)->clearCache($company->id, $subAdmin->id);

        $this->assertTrue($subAdmin->fresh()->can('settings.modules.manage'));
    }

    public function test_operator_without_roles_manage_permission_cannot_open_override_modal(): void
    {
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        $operator = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => false,
            'default_company_id' => $company->id,
        ]);
        $operator->companies()->attach($company->id, ['is_default' => true, 'is_active' => true]);

        $target = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => false,
            'default_company_id' => $company->id,
        ]);
        $target->companies()->attach($company->id, ['is_default' => true, 'is_active' => true]);

        app(CompanyContext::class)->set($company);
        $this->actingAs($operator);

        Livewire::test('accesscontrol::users.permissions-modal')
            ->dispatch('open-user-permissions-modal', userId: $target->id)
            ->assertForbidden();
    }

    public function test_non_super_admin_cannot_modify_own_permission_overrides(): void
    {
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        $subAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => false,
            'default_company_id' => $company->id,
        ]);
        $subAdmin->companies()->attach($company->id, ['is_default' => true, 'is_active' => true]);

        $context = app(CompanyContext::class);
        $registrar = app(PermissionRegistrar::class);
        $context->set($company);

        $adminRole = Role::query()->where('company_id', $company->id)->where('name', 'company_admin')->firstOrFail();
        $subAdmin->assignRole($adminRole);
        $registrar->forgetCachedPermissions();

        $this->actingAs($subAdmin);

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        app(\Modules\AccessControl\Application\Actions\SaveUserPermissionsAction::class)->execute(
            actor: $subAdmin,
            company: $company,
            targetUser: $subAdmin,
            overrides: ['settings.modules.manage' => 'deny'],
        );
    }
}
