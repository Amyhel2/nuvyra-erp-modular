<?php

declare(strict_types=1);

namespace Tests\Feature\Organization;

use App\Core\Modules\Models\CompanyModule;
use App\Core\Modules\Models\Module;
use App\Core\Modules\ModuleAccessService;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Branch;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\AuditLog;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class CompanyAndBranchManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_authorized_user_can_view_companies_and_branches_pages(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('organization.companies.index'))
            ->assertOk()
            ->assertSee('Empresas')
            ->assertSee('Mi Empresa');

        $this->actingAs($admin)
            ->get(route('organization.branches.index'))
            ->assertOk()
            ->assertSee('Sucursales')
            ->assertSee('Casa Matriz');
    }

    public function test_user_without_permission_receives_403_on_organization_routes(): void
    {
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        $user = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => false,
            'default_company_id' => $company->id,
        ]);
        $user->companies()->attach($company->id, ['is_default' => true, 'is_active' => true]);

        $this->actingAs($user)
            ->get(route('organization.companies.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('organization.branches.index'))
            ->assertForbidden();
    }

    public function test_routes_return_403_when_organization_module_is_suspended(): void
    {
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $orgModule = Module::query()->where('code', 'organization')->firstOrFail();

        CompanyModule::query()
            ->where('company_id', $company->id)
            ->where('module_id', $orgModule->id)
            ->update(['status' => 'suspended']);
        app(ModuleAccessService::class)->clearCache($company->id);

        $this->actingAs($admin)
            ->get(route('organization.companies.index'))
            ->assertForbidden();
    }

    public function test_creating_company_provisions_main_branch_core_modules_roles_and_audit(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $this->actingAs($admin);

        Livewire::test('organization::companies.form-modal')
            ->dispatch('open-company-modal')
            ->set('code', 'COMP-002')
            ->set('trade_name', 'Andina Comercial')
            ->set('legal_name', 'Andina Comercial S.R.L.')
            ->set('tax_id_type', 'NIT')
            ->set('tax_id', '1020304050')
            ->set('city', 'Santa Cruz')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('company-saved');

        $newCompany = Company::query()->where('code', 'COMP-002')->firstOrFail();

        $this->assertSame(1, Branch::withoutCompanyScope()->where('company_id', $newCompany->id)->where('is_main', true)->count());
        $this->assertSame(
            ['organization', 'access_control', 'settings'],
            app(ModuleAccessService::class)->enabledModuleCodes($newCompany->id),
        );
        $this->assertSame(3, Role::query()->where('company_id', $newCompany->id)->count());
        $this->assertTrue($newCompany->users()->where('users.id', $admin->id)->exists());
        $this->assertTrue(
            AuditLog::query()
                ->where('company_id', $newCompany->id)
                ->where('module_code', 'organization')
                ->where('action', 'created')
                ->where('auditable_id', $newCompany->id)
                ->exists(),
        );
    }

    public function test_updating_company_persists_changes_and_logs_audit(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        $this->actingAs($admin);

        Livewire::test('organization::companies.form-modal')
            ->dispatch('open-company-modal', companyId: $company->id)
            ->set('trade_name', 'Mi Empresa Actualizada')
            ->set('tax_id', '99887766')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('company-saved');

        $company->refresh();
        $this->assertSame('Mi Empresa Actualizada', $company->trade_name);
        $this->assertSame('99887766', $company->tax_id);
        $this->assertTrue(
            AuditLog::query()
                ->where('company_id', $company->id)
                ->where('module_code', 'organization')
                ->where('action', 'updated')
                ->where('auditable_id', $company->id)
                ->exists(),
        );
    }

    public function test_branch_crud_main_switch_and_protection_against_deactivating_main(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        app(CompanyContext::class)->set($company);
        $this->actingAs($admin);

        $mainBranch = Branch::query()->where('is_main', true)->firstOrFail();

        // Intentar desactivar la sucursal principal -> bloqueado con mensaje de error
        Livewire::test('organization::branches.index')
            ->call('toggleStatus', $mainBranch->id)
            ->assertSee('No puedes desactivar la sucursal principal');
        $this->assertTrue($mainBranch->fresh()->is_active);

        // Crear nueva sucursal marcada como principal
        Livewire::test('organization::branches.form-modal')
            ->dispatch('open-branch-modal')
            ->set('code', 'SUC-002')
            ->set('name', 'Sucursal Norte')
            ->set('city', 'Cochabamba')
            ->set('is_main', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('branch-saved');

        $newMain = Branch::query()->where('code', 'SUC-002')->firstOrFail();
        $this->assertTrue($newMain->is_main);
        $this->assertFalse($mainBranch->fresh()->is_main);

        // Ahora sí se puede desactivar la anterior sucursal principal
        Livewire::test('organization::branches.index')
            ->call('toggleStatus', $mainBranch->id);
        $this->assertFalse($mainBranch->fresh()->is_active);
    }

    public function test_company_switcher_changes_active_company_and_scopes_branches(): void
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
        Branch::withoutCompanyScope()->create([
            'company_id' => $companyB->id,
            'code' => 'SUC-B1',
            'name' => 'Sucursal Exclusiva B',
            'is_main' => true,
            'is_active' => true,
        ]);

        app(CompanyContext::class)->set($companyA);
        $this->actingAs($admin);

        Livewire::test('organization::branches.index')
            ->assertSee('SUC-001')
            ->assertDontSee('SUC-B1');

        Livewire::test('organization::company-switcher')
            ->call('switchCompany', $companyB->id)
            ->assertRedirect(route('dashboard'));

        $this->assertSame($companyB->id, session('active_company_id'));
        $this->assertSame($companyB->id, app(CompanyContext::class)->id());

        Livewire::test('organization::branches.index')
            ->assertSee('SUC-B1')
            ->assertDontSee('SUC-001');
    }
}
