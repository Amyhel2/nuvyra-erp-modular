<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\AuditLog;
use Tests\TestCase;

final class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_root_to_login(): void
    {
        $this->get('/')
            ->assertRedirect(route('login'));
    }

    public function test_guest_is_redirected_from_dashboard_to_login(): void
    {
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_login_page_renders_system_identity(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee(config('app.name', 'NUVYRA ERP'))
            ->assertSee('Iniciar sesión');
    }

    public function test_user_can_authenticate_with_valid_credentials_and_records_audit(): void
    {
        $user = User::factory()->create([
            'email' => 'usuario@nuvyra.local',
            'password' => 'Secret123!',
            'status' => 'active',
        ]);

        Livewire::test('pages::auth.login')
            ->set('email', 'usuario@nuvyra.local')
            ->set('password', 'Secret123!')
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);

        $user->refresh();
        $this->assertNotNull($user->last_login_at);

        $this->assertTrue(
            AuditLog::query()
                ->where('user_id', $user->id)
                ->where('module_code', 'access_control')
                ->where('action', 'login')
                ->exists(),
        );
    }

    public function test_suspended_user_cannot_authenticate(): void
    {
        User::factory()->create([
            'email' => 'suspendido@nuvyra.local',
            'password' => 'Secret123!',
            'status' => 'suspended',
        ]);

        $component = Livewire::test('pages::auth.login')
            ->set('email', 'suspendido@nuvyra.local')
            ->set('password', 'Secret123!')
            ->call('authenticate')
            ->assertHasErrors(['email']);

        $this->assertStringContainsString(
            'inactiva o suspendida',
            $component->errors()->first('email'),
        );
        $this->assertGuest();
    }

    public function test_user_cannot_authenticate_with_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'usuario@nuvyra.local',
            'password' => 'Secret123!',
        ]);

        Livewire::test('pages::auth.login')
            ->set('email', 'usuario@nuvyra.local')
            ->set('password', 'wrong-password')
            ->call('authenticate')
            ->assertHasErrors(['email']);

        $this->assertGuest();
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        User::factory()->create([
            'email' => 'bloqueo@nuvyra.local',
            'password' => 'Secret123!',
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            Livewire::test('pages::auth.login')
                ->set('email', 'bloqueo@nuvyra.local')
                ->set('password', 'incorrecta')
                ->call('authenticate')
                ->assertHasErrors(['email']);
        }

        $response = Livewire::test('pages::auth.login')
            ->set('email', 'bloqueo@nuvyra.local')
            ->set('password', 'Secret123!')
            ->call('authenticate')
            ->assertHasErrors(['email']);

        $this->assertStringContainsString(
            'Demasiados intentos fallidos',
            $response->errors()->first('email'),
        );
        $this->assertGuest();
    }

    public function test_authenticated_user_sees_welcome_dashboard(): void
    {
        $user = User::factory()->create([
            'name' => 'Carlos Mendoza',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Bienvenido, Carlos Mendoza');
    }

    public function test_authenticated_user_is_redirected_from_login_to_dashboard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('login'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
