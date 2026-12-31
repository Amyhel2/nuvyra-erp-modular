<?php

declare(strict_types=1);

namespace Tests\Feature\AccessControl;

use App\Core\Modules\Models\CompanyModule;
use App\Core\Modules\Models\Module;
use App\Core\Modules\ModuleAccessService;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\AccessControl\Infrastructure\Persistence\Eloquent\Models\Person;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\AuditLog;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class AccessControlManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_authorized_user_can_access_all_access_control_pages(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();

        $this->actingAs($admin)->get(route('access_control.people.index'))->assertOk()->assertSee('Personas');
        $this->actingAs($admin)->get(route('access_control.users.index'))->assertOk()->assertSee('Usuarios');
        $this->actingAs($admin)->get(route('access_control.roles.index'))->assertOk()->assertSee('Roles y permisos');
    }

    public function test_unauthorized_user_and_suspended_module_receive_403(): void
    {
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        $user = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => false,
            'default_company_id' => $company->id,
        ]);
        $user->companies()->attach($company->id, ['is_default' => true, 'is_active' => true]);

        $this->actingAs($user)->get(route('access_control.people.index'))->assertForbidden();
        $this->actingAs($user)->get(route('access_control.users.index'))->assertForbidden();
        $this->actingAs($user)->get(route('access_control.roles.index'))->assertForbidden();

        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $module = Module::query()->where('code', 'access_control')->firstOrFail();
        CompanyModule::query()
            ->where('company_id', $company->id)
            ->where('module_id', $module->id)
            ->update(['status' => 'suspended']);
        app(ModuleAccessService::class)->clearCache($company->id);

        $this->actingAs($admin)->get(route('access_control.people.index'))->assertForbidden();
    }

    public function test_person_crud_document_uniqueness_and_status_toggle(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        app(CompanyContext::class)->set($company);
        $this->actingAs($admin);

        Livewire::test('accesscontrol::people.form-modal')
            ->dispatch('open-person-modal')
            ->set('first_name', 'María')
            ->set('last_name', 'Gómez')
            ->set('document_type', 'CI')
            ->set('document_number', '4567890')
            ->set('document_extension', 'SC')
            ->set('mobile', '70012345')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('person-saved');

        $person = Person::query()->where('document_number', '4567890')->firstOrFail();
        $this->assertSame('María Gómez', $person->full_name);

        // Duplicado en misma empresa -> error de validación
        Livewire::test('accesscontrol::people.form-modal')
            ->dispatch('open-person-modal')
            ->set('first_name', 'Otro')
            ->set('last_name', 'Nombre')
            ->set('document_type', 'CI')
            ->set('document_number', '4567890')
            ->call('save')
            ->assertHasErrors(['document_number']);

        // Toggle status
        Livewire::test('accesscontrol::people.index')
            ->call('toggleStatus', $person->id);
        $this->assertFalse($person->fresh()->is_active);
    }

    public function test_user_crud_role_assignment_self_suspend_guard_and_no_password_in_audit(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        app(CompanyContext::class)->set($company);
        $this->actingAs($admin);

        $person = Person::query()->create([
            'first_name' => 'Jorge',
            'last_name' => 'Paredes',
            'document_type' => 'CI',
            'document_number' => '9988776',
        ]);

        $treasurerRole = Role::query()
            ->where('company_id', $company->id)
            ->where('name', 'treasurer')
            ->firstOrFail();

        Livewire::test('accesscontrol::users.form-modal')
            ->dispatch('open-user-modal')
            ->set('name', 'Jorge Paredes')
            ->set('email', 'jorge@nuvyra.local')
            ->set('password', 'ClaveSegura123!')
            ->set('person_id', $person->id)
            ->set('selectedRoleIds', [$treasurerRole->id])
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('user-saved');

        $newUser = User::query()->where('email', 'jorge@nuvyra.local')->firstOrFail();
        $this->assertSame($person->id, $newUser->person_id);
        $this->assertTrue($newUser->companies()->where('companies.id', $company->id)->exists());

        app(PermissionRegistrar::class)->setPermissionsTeamId($company->id);
        $this->assertTrue($newUser->fresh()->hasRole('treasurer'));

        // Verificar que audit_logs no guarda la contraseña
        $audit = AuditLog::query()
            ->where('module_code', 'access_control')
            ->where('action', 'created')
            ->where('auditable_type', User::class)
            ->where('auditable_id', $newUser->id)
            ->firstOrFail();
        $this->assertArrayNotHasKey('password', $audit->new_values ?? []);

        // No puede suspenderse a sí mismo
        Livewire::test('accesscontrol::users.index')
            ->call('toggleStatus', $admin->id)
            ->assertSee('No puedes suspender tu propia cuenta');
        $this->assertSame('active', $admin->fresh()->status);

        // Sí puede suspender a otro usuario
        Livewire::test('accesscontrol::users.index')
            ->call('toggleStatus', $newUser->id);
        $this->assertSame('suspended', $newUser->fresh()->status);
    }

    public function test_role_matrix_preserves_inactive_module_permissions_and_protects_system_roles(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        app(CompanyContext::class)->set($company);
        $this->actingAs($admin);

        // Suspendemos treasury para probar preservación de permisos de módulos inactivos
        $treasuryModule = Module::query()->where('code', 'treasury')->firstOrFail();
        CompanyModule::query()
            ->where('company_id', $company->id)
            ->where('module_id', $treasuryModule->id)
            ->update(['status' => 'suspended']);
        app(ModuleAccessService::class)->clearCache($company->id);

        // treasurer tiene permisos de treasury.* (módulo apagado) y organization.partners.view
        $treasurer = Role::query()
            ->where('company_id', $company->id)
            ->where('name', 'treasurer')
            ->firstOrFail();

        $this->assertTrue($treasurer->hasPermissionTo('treasury.movements.create'));

        // Editamos el rol desde la matriz (donde solo aparecen módulos activos)
        Livewire::test('accesscontrol::roles.form-modal')
            ->dispatch('open-role-modal', roleId: $treasurer->id)
            ->set('display_name', 'Tesorero Principal')
            ->set('selectedPermissions', ['organization.companies.view', 'organization.partners.view'])
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('role-saved');

        $treasurer->refresh();
        $this->assertSame('Tesorero Principal', $treasurer->display_name);
        // Debe conservar los permisos de treasury.* aunque ese módulo esté apagado
        $this->assertTrue($treasurer->hasPermissionTo('treasury.movements.create'));
        $this->assertTrue($treasurer->hasPermissionTo('organization.companies.view'));

        // No se puede eliminar un rol de sistema
        Livewire::test('accesscontrol::roles.index')
            ->call('deleteRole', $treasurer->id)
            ->assertSee('Los roles base del sistema no pueden eliminarse');
        $this->assertDatabaseHas('roles', ['id' => $treasurer->id]);

        // Crear y eliminar un rol personalizado sin usuarios
        Livewire::test('accesscontrol::roles.form-modal')
            ->dispatch('open-role-modal')
            ->set('display_name', 'Auditor Externo')
            ->set('selectedPermissions', ['settings.audit.view'])
            ->call('save')
            ->assertHasNoErrors();

        $customRole = Role::query()
            ->where('company_id', $company->id)
            ->where('name', 'auditor_externo')
            ->firstOrFail();

        Livewire::test('accesscontrol::roles.index')
            ->call('deleteRole', $customRole->id)
            ->assertSee('eliminado correctamente');
        $this->assertDatabaseMissing('roles', ['id' => $customRole->id]);
    }
}
