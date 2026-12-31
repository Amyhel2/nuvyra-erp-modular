<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Modules\Models\CompanyModule;
use App\Core\Modules\Models\Module;
use App\Core\Modules\ModuleAccessService;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Modules\AccessControl\Infrastructure\Persistence\Eloquent\Models\Person;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Branch;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class MultiCompanyAndModuleGatingTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_is_idempotent_and_creates_bolivia_defaults(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(15, Module::query()->count());
        $this->assertDatabaseHas('currencies', ['code' => 'BOB', 'is_base' => true]);
        $this->assertDatabaseHas('currencies', ['code' => 'USD', 'is_base' => false]);
        $this->assertDatabaseHas('companies', ['code' => 'COMP-001', 'country_code' => 'BO', 'tax_id_type' => 'NIT']);
        $this->assertSame(1, Company::query()->count());
        $this->assertSame(1, Branch::withoutCompanyScope()->count());
        $this->assertSame(3, Role::query()->count());

        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        $enabledCodes = app(ModuleAccessService::class)->enabledModuleCodes($company->id);
        $this->assertSame(['organization', 'access_control', 'settings', 'treasury'], $enabledCodes);
    }

    public function test_belongs_to_company_isolates_branches_and_people(): void
    {
        $this->seed(DatabaseSeeder::class);

        $bob = Currency::query()->where('code', 'BOB')->firstOrFail();

        $companyA = Company::query()->where('code', 'COMP-001')->firstOrFail();
        $companyB = Company::query()->create([
            'code' => 'COMP-002',
            'legal_name' => 'Empresa B SRL',
            'trade_name' => 'Empresa B',
            'tax_id_type' => 'NIT',
            'country_code' => 'BO',
            'base_currency_id' => $bob->id,
            'status' => 'active',
        ]);

        $context = app(CompanyContext::class);

        $context->set($companyA);
        $personA = Person::query()->create([
            'first_name' => 'Ana',
            'last_name' => 'Quispe',
            'document_type' => 'CI',
            'document_number' => '1234567',
        ]);

        $context->set($companyB);
        $branchB = Branch::query()->create([
            'code' => 'SUC-B1',
            'name' => 'Sucursal Empresa B',
            'is_main' => true,
        ]);
        $personB = Person::query()->create([
            'first_name' => 'Luis',
            'last_name' => 'Rojas',
            'document_type' => 'CI',
            'document_number' => '7654321',
        ]);

        $context->set($companyA);
        $this->assertSame(1, Branch::query()->count());
        $this->assertFalse(Branch::query()->whereKey($branchB->id)->exists());
        $this->assertTrue(Person::query()->whereKey($personA->id)->exists());
        $this->assertFalse(Person::query()->whereKey($personB->id)->exists());

        $context->set($companyB);
        $this->assertSame(1, Branch::query()->count());
        $this->assertTrue(Branch::query()->whereKey($branchB->id)->exists());
        $this->assertTrue(Person::query()->whereKey($personB->id)->exists());
        $this->assertFalse(Person::query()->whereKey($personA->id)->exists());

        $context->clear();
    }

    public function test_module_middleware_allows_active_modules_and_blocks_inactive_or_expired(): void
    {
        $this->seed(DatabaseSeeder::class);

        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        $user = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();

        Route::middleware(['web', 'auth', 'module:organization'])
            ->get('/_test/org', fn () => response('OK'));
        Route::middleware(['web', 'auth', 'module:treasury'])
            ->get('/_test/treasury', fn () => response('OK'));

        // Organización está activo -> 200
        $this->actingAs($user)
            ->get('/_test/org')
            ->assertOk();

        // Deshabilitamos Tesorería -> 403
        $treasuryModule = Module::query()->where('code', 'treasury')->firstOrFail();
        CompanyModule::query()->updateOrCreate(
            ['company_id' => $company->id, 'module_id' => $treasuryModule->id],
            ['status' => 'suspended', 'source' => 'plan', 'enabled_at' => now(), 'expires_at' => null],
        );
        app(ModuleAccessService::class)->clearCache($company->id);

        $this->actingAs($user)
            ->get('/_test/treasury')
            ->assertForbidden();

        // Habilitamos Tesorería con fecha futura -> 200
        CompanyModule::query()->updateOrCreate(
            ['company_id' => $company->id, 'module_id' => $treasuryModule->id],
            ['status' => 'active', 'source' => 'addon', 'enabled_at' => now(), 'expires_at' => now()->addDay()],
        );
        app(ModuleAccessService::class)->clearCache($company->id);

        $this->actingAs($user)
            ->get('/_test/treasury')
            ->assertOk();

        // Expiramos Tesorería -> 403
        CompanyModule::query()
            ->where('company_id', $company->id)
            ->where('module_id', $treasuryModule->id)
            ->update(['expires_at' => now()->subMinute()]);
        app(ModuleAccessService::class)->clearCache($company->id);

        $this->actingAs($user)
            ->get('/_test/treasury')
            ->assertForbidden();
    }

    public function test_spatie_roles_and_permissions_are_isolated_per_company(): void
    {
        $this->seed(DatabaseSeeder::class);

        $companyA = Company::query()->where('code', 'COMP-001')->firstOrFail();
        $companyB = Company::query()->create([
            'code' => 'COMP-002',
            'legal_name' => 'Segunda Empresa SRL',
            'trade_name' => 'Segunda Empresa',
            'tax_id_type' => 'NIT',
            'country_code' => 'BO',
            'status' => 'active',
        ]);

        $user = User::factory()->create([
            'email' => 'operador@nuvyra.local',
            'status' => 'active',
            'is_super_admin' => false,
            'default_company_id' => $companyA->id,
        ]);
        $user->companies()->attach([$companyA->id, $companyB->id]);

        $context = app(CompanyContext::class);
        $registrar = app(PermissionRegistrar::class);

        $context->set($companyA);
        $roleA = Role::query()
            ->where('company_id', $companyA->id)
            ->where('name', 'company_admin')
            ->firstOrFail();
        $user->assignRole($roleA);
        $registrar->forgetCachedPermissions();

        $this->assertTrue($user->fresh()->can('organization.companies.update'));

        $context->set($companyB);
        $registrar->forgetCachedPermissions();

        $this->assertFalse($user->fresh()->can('organization.companies.update'));

        $context->clear();
    }
}
