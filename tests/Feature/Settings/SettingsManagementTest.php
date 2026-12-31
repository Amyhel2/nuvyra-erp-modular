<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use App\Core\Modules\Models\Module;
use App\Core\Modules\Models\Plan;
use App\Core\Modules\ModuleAccessService;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\AuditLog;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;
use Tests\TestCase;

final class SettingsManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_authorized_user_can_access_settings_pages_and_unauthorized_gets_403(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();

        $this->actingAs($admin)->get(route('settings.modules.index'))->assertOk()->assertSee('Módulos por empresa');
        $this->actingAs($admin)->get(route('settings.currencies.index'))->assertOk()->assertSee('Monedas');
        $this->actingAs($admin)->get(route('settings.audit.index'))->assertOk()->assertSee('Auditoría');

        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        $restricted = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => false,
            'default_company_id' => $company->id,
        ]);
        $restricted->companies()->attach($company->id, ['is_default' => true, 'is_active' => true]);

        $this->actingAs($restricted)->get(route('settings.modules.index'))->assertForbidden();
        $this->actingAs($restricted)->get(route('settings.currencies.index'))->assertForbidden();
        $this->actingAs($restricted)->get(route('settings.audit.index'))->assertForbidden();
    }

    public function test_toggle_company_module_and_protect_core_modules(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        app(CompanyContext::class)->set($company);
        $this->actingAs($admin);

        $treasury = Module::query()->where('code', 'treasury')->firstOrFail();
        $organization = Module::query()->where('code', 'organization')->firstOrFail();

        // Desactivar Tesorería (inicia activo en COMP-001)
        Livewire::test('settings::modules.index')
            ->call('toggleModule', $treasury->id)
            ->assertRedirect(route('settings.modules.index'));

        $this->assertFalse(app(ModuleAccessService::class)->isEnabled('treasury', $company->id));

        // Activar Tesorería nuevamente
        Livewire::test('settings::modules.index')
            ->call('toggleModule', $treasury->id)
            ->assertRedirect(route('settings.modules.index'));

        $this->assertTrue(app(ModuleAccessService::class)->isEnabled('treasury', $company->id));
        $this->assertTrue(
            AuditLog::query()
                ->where('company_id', $company->id)
                ->where('module_code', 'settings')
                ->where('action', 'module_toggled')
                ->exists(),
        );

        // No permite desactivar módulo núcleo (organization)
        Livewire::test('settings::modules.index')
            ->call('toggleModule', $organization->id)
            ->assertSee('Los módulos núcleo del sistema no pueden desactivarse');

        $this->assertTrue(app(ModuleAccessService::class)->isEnabled('organization', $company->id));
    }

    public function test_apply_plan_activates_included_modules_and_updates_company_plan(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        app(CompanyContext::class)->set($company);
        $this->actingAs($admin);

        $pymePlan = Plan::query()->where('code', 'pyme')->firstOrFail();

        Livewire::test('settings::modules.index')
            ->call('applyPlan', $pymePlan->id)
            ->assertRedirect(route('settings.modules.index'));

        $this->assertSame($pymePlan->id, $company->fresh()->plan_id);
        $this->assertTrue(app(ModuleAccessService::class)->isEnabled('treasury', $company->id));
        $this->assertTrue(app(ModuleAccessService::class)->isEnabled('sales', $company->id));
        $this->assertFalse(app(ModuleAccessService::class)->isEnabled('manufacturing', $company->id));
    }

    public function test_currency_crud_base_switch_and_protection_against_deactivating_base(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        app(CompanyContext::class)->set($company);
        $this->actingAs($admin);

        $bob = Currency::query()->where('code', 'BOB')->firstOrFail();

        // No permite desactivar la moneda base
        Livewire::test('settings::currencies.index')
            ->call('toggleStatus', $bob->id)
            ->assertSee('No puedes desactivar la moneda base');
        $this->assertTrue($bob->fresh()->is_active);

        // Crear nueva moneda PEN y marcarla como base
        Livewire::test('settings::currencies.form-modal')
            ->dispatch('open-currency-modal')
            ->set('code', 'pen')
            ->set('name', 'Sol Peruano')
            ->set('symbol', 'S/')
            ->set('exchange_rate', '2.500000')
            ->set('is_base', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('currency-saved');

        $pen = Currency::query()->where('code', 'PEN')->firstOrFail();
        $this->assertTrue($pen->is_base);
        $this->assertSame('1.000000', (string) $pen->exchange_rate);
        $this->assertFalse($bob->fresh()->is_base);
    }

    public function test_audit_viewer_is_scoped_to_active_company(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $companyA = Company::query()->where('code', 'COMP-001')->firstOrFail();
        $companyB = Company::query()->create([
            'code' => 'COMP-002',
            'legal_name' => 'Otra Empresa SRL',
            'trade_name' => 'Otra Empresa',
            'tax_id_type' => 'NIT',
            'country_code' => 'BO',
            'status' => 'active',
        ]);

        AuditLog::query()->create([
            'company_id' => $companyA->id,
            'user_id' => $admin->id,
            'module_code' => 'settings',
            'action' => 'alpha_event_only',
            'ip_address' => '10.0.0.1',
            'created_at' => now(),
        ]);

        AuditLog::query()->create([
            'company_id' => $companyB->id,
            'user_id' => $admin->id,
            'module_code' => 'settings',
            'action' => 'beta_event_only',
            'ip_address' => '10.0.0.2',
            'created_at' => now(),
        ]);

        app(CompanyContext::class)->set($companyA);
        $this->actingAs($admin);

        Livewire::test('settings::audit.index')
            ->assertSee('alpha_event_only')
            ->assertDontSee('beta_event_only');

        app(CompanyContext::class)->set($companyB);

        Livewire::test('settings::audit.index')
            ->assertSee('beta_event_only')
            ->assertDontSee('alpha_event_only');
    }
}
