<?php

declare(strict_types=1);

namespace Tests\Feature\Treasury;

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
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Partner;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\AuditLog;
use Modules\Treasury\Application\Queries\TreasurySummaryQuery;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CapitalCommitment;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\CashMovement;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\FinancialObligation;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryAccount;
use Modules\Treasury\Infrastructure\Persistence\Eloquent\Models\TreasuryCategory;
use Tests\TestCase;

final class TreasuryManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_authorized_user_can_access_all_treasury_and_partner_pages(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();

        $this->actingAs($admin)->get(route('organization.partners.index'))->assertOk()->assertSee('Socios');
        $this->actingAs($admin)->get(route('treasury.movements.index'))->assertOk()->assertSee('Flujo de caja');
        $this->actingAs($admin)->get(route('treasury.contributions.index'))->assertOk()->assertSee('Aportes de socios');
        $this->actingAs($admin)->get(route('treasury.obligations.index'))->assertOk()->assertSee('Obligaciones y pagos');
        $this->actingAs($admin)->get(route('treasury.accounts.index'))->assertOk()->assertSee('Cuentas y categorías');
    }

    public function test_treasury_routes_return_403_when_module_disabled_or_unauthorized(): void
    {
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        $restricted = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => false,
            'default_company_id' => $company->id,
        ]);
        $restricted->companies()->attach($company->id, ['is_default' => true, 'is_active' => true]);

        $this->actingAs($restricted)->get(route('treasury.movements.index'))->assertForbidden();

        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $treasury = Module::query()->where('code', 'treasury')->firstOrFail();
        CompanyModule::query()
            ->where('company_id', $company->id)
            ->where('module_id', $treasury->id)
            ->update(['status' => 'suspended']);
        app(ModuleAccessService::class)->clearCache($company->id);

        $this->actingAs($admin)->get(route('treasury.movements.index'))->assertForbidden();
    }

    public function test_full_partner_contribution_bank_payment_and_void_reversal_flow(): void
    {
        $admin = User::query()->where('email', 'admin@nuvyra.local')->firstOrFail();
        $company = Company::query()->where('code', 'COMP-001')->firstOrFail();
        app(CompanyContext::class)->set($company);
        $this->actingAs($admin);

        // 1. Crear persona y registrarla como socio
        $person = Person::query()->create([
            'first_name' => 'Elena',
            'last_name' => 'Vargas',
            'document_type' => 'CI',
            'document_number' => '8123456',
        ]);

        Livewire::test('organization::partners.form-modal')
            ->dispatch('open-partner-modal')
            ->set('person_id', $person->id)
            ->set('code', 'SOC-001')
            ->set('partner_type', 'socio')
            ->set('ownership_percentage', '50')
            ->call('save')
            ->assertHasNoErrors();

        $partner = Partner::query()->where('code', 'SOC-001')->firstOrFail();
        $bankAccount = TreasuryAccount::query()->where('code', 'BCO-01')->firstOrFail();

        // 2. Crear compromiso de aporte de 1000 Bs (cuotas de 500 Bs)
        Livewire::test('treasury::contributions.commitment-modal')
            ->dispatch('open-commitment-modal')
            ->set('partner_id', $partner->id)
            ->set('title', 'Fondo pago banco')
            ->set('target_amount', '1000')
            ->set('installment_amount', '500')
            ->call('save')
            ->assertHasNoErrors();

        $commitment = CapitalCommitment::query()->firstOrFail();
        $this->assertSame('active', $commitment->status);

        // 3. Registrar primer aporte (500 Bs) -> genera ingreso en BCO-01, sigue 'active'
        Livewire::test('treasury::contributions.payment-modal')
            ->dispatch('open-contribution-payment-modal', commitmentId: $commitment->id)
            ->set('account_id', $bankAccount->id)
            ->set('amount', '500')
            ->set('period_label', '2026-12')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('active', $commitment->fresh()->status);
        $this->assertSame(500.0, app(TreasurySummaryQuery::class)->totalBalance($company->id));

        // 4. Registrar segundo aporte (500 Bs) -> completa el compromiso ('completed')
        Livewire::test('treasury::contributions.payment-modal')
            ->dispatch('open-contribution-payment-modal', commitmentId: $commitment->id)
            ->set('account_id', $bankAccount->id)
            ->set('amount', '500')
            ->set('period_label', '2026-12')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('completed', $commitment->fresh()->status);
        $this->assertSame(1000.0, app(TreasurySummaryQuery::class)->totalBalance($company->id));

        // 5. Registrar obligación bancaria y pagar cuota de 400 Bs -> saldo queda en 600 Bs
        $bankCategory = TreasuryCategory::query()->where('code', 'EGR-BANCO')->firstOrFail();
        Livewire::test('treasury::obligations.form-modal')
            ->dispatch('open-obligation-modal')
            ->set('category_id', $bankCategory->id)
            ->set('creditor_name', 'Banco Unión')
            ->set('title', 'Préstamo inicial')
            ->set('obligation_type', 'bank_loan')
            ->set('installment_amount', '400')
            ->set('due_day', '15')
            ->call('save')
            ->assertHasNoErrors();

        $obligation = FinancialObligation::query()->firstOrFail();
        Livewire::test('treasury::obligations.payment-modal')
            ->dispatch('open-obligation-payment-modal', obligationId: $obligation->id)
            ->set('account_id', $bankAccount->id)
            ->set('amount', '400')
            ->set('period_label', '2026-12')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(600.0, app(TreasurySummaryQuery::class)->totalBalance($company->id));

        // 6. Anular el último aporte (500 Bs) -> saldo baja a 100 Bs y compromiso vuelve a 'active'
        $lastIncome = CashMovement::query()->where('type', 'income')->latest('id')->firstOrFail();
        Livewire::test('treasury::movements.void-modal')
            ->dispatch('open-void-movement-modal', movementId: $lastIncome->id)
            ->set('void_reason', 'Registro duplicado por error')
            ->call('confirmVoid')
            ->assertHasNoErrors();

        $this->assertSame('voided', $lastIncome->fresh()->status);
        $this->assertSame('active', $commitment->fresh()->status);
        $this->assertSame(100.0, app(TreasurySummaryQuery::class)->totalBalance($company->id));
        $this->assertTrue(
            AuditLog::query()
                ->where('company_id', $company->id)
                ->where('module_code', 'treasury')
                ->where('action', 'voided')
                ->exists(),
        );
    }

    public function test_treasury_data_is_isolated_between_companies(): void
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

        app(CompanyContext::class)->set($companyA);
        $this->actingAs($admin);

        Livewire::test('treasury::movements.form-modal')
            ->dispatch('open-movement-modal', type: 'expense')
            ->set('description', 'Gasto exclusivo Empresa A')
            ->set('amount', '150')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, CashMovement::query()->count());

        app(CompanyContext::class)->set($companyB);
        $this->assertSame(0, CashMovement::query()->count());
        $this->assertSame(0.0, app(TreasurySummaryQuery::class)->totalBalance($companyB->id));
    }
}
