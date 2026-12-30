<?php

use App\Core\Auth\Actions\AuthenticateUserAction;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::guest')] #[Title('Iniciar sesión')] class extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    /**
     * @return array<string, list<string>>
     */
    protected function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'email.required' => 'Ingresa tu correo electrónico.',
            'email.email' => 'Ingresa un correo electrónico válido.',
            'password.required' => 'Ingresa tu contraseña.',
        ];
    }

    public function authenticate(AuthenticateUserAction $action): void
    {
        $this->validate();

        $action->execute(
            email: $this->email,
            password: $this->password,
            remember: $this->remember,
            ipAddress: request()->ip() ?? 'unknown',
        );

        $this->redirectIntended(default: route('dashboard'), navigate: false);
    }
};
?>

<div class="rounded-xl border border-border-subtle bg-surface p-8 shadow-sm">
    {{-- Identidad del sistema y empresa --}}
    <div class="mb-7 text-center">
        <div class="mb-4 flex justify-center">
            <span class="inline-flex h-12 w-12 items-center justify-center rounded-xl bg-primary text-white shadow-xs" aria-hidden="true">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M5 19V5l7 7 7-7v14" />
                    <path d="M5 19h14" opacity="0.55" />
                </svg>
            </span>
        </div>

        <h1 class="text-xl font-semibold tracking-tight text-ink">
            {{ config('app.name', 'NUVYRA ERP') }}
        </h1>

        @if (filled(config('app.company_name')))
            <p class="mt-1 text-sm font-medium text-primary">
                {{ config('app.company_name') }}
            </p>
        @else
            <p class="mt-1 text-sm text-ink-muted">
                Acceso al sistema empresarial
            </p>
        @endif
    </div>

    {{-- Alerta general de error de autenticación --}}
    @if ($errors->has('email'))
        <x-ui.alert type="error" class="mb-5">
            {{ $errors->first('email') }}
        </x-ui.alert>
    @endif

    {{-- Formulario de acceso --}}
    <form wire:submit="authenticate" class="space-y-5" novalidate>
        <div>
            <label for="email" class="mb-1.5 block text-sm font-medium text-ink">
                Correo electrónico
            </label>
            <input
                id="email"
                name="email"
                type="email"
                wire:model="email"
                autocomplete="email"
                autofocus
                required
                placeholder="usuario@empresa.com"
                class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3.5 py-2.5 text-sm text-ink placeholder:text-ink-muted/60 transition-colors focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
            />
        </div>

        <div x-data="{ show: false }">
            <label for="password" class="mb-1.5 block text-sm font-medium text-ink">
                Contraseña
            </label>
            <div class="relative">
                <input
                    id="password"
                    name="password"
                    :type="show ? 'text' : 'password'"
                    wire:model="password"
                    autocomplete="current-password"
                    required
                    placeholder="Ingresa tu contraseña"
                    class="block w-full rounded-lg border border-border-strong bg-surface-elevated px-3.5 py-2.5 pr-11 text-sm text-ink placeholder:text-ink-muted/60 transition-colors focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                />
                <button
                    type="button"
                    @click="show = !show"
                    class="absolute inset-y-0 right-0 flex items-center px-3 text-ink-muted hover:text-ink"
                    :aria-label="show ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                >
                    <svg x-show="!show" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z" />
                        <circle cx="12" cy="12" r="3" />
                    </svg>
                    <svg x-cloak x-show="show" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24" />
                        <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
                        <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
                        <line x1="2" x2="22" y1="2" y2="22" />
                    </svg>
                </button>
            </div>
            @error('password')
                <p class="mt-1.5 text-xs font-medium text-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex items-center justify-between">
            <label for="remember" class="inline-flex cursor-pointer items-center gap-2 text-sm text-ink-muted">
                <input
                    id="remember"
                    name="remember"
                    type="checkbox"
                    wire:model="remember"
                    class="h-4 w-4 rounded border-border-strong text-primary focus:ring-primary/30"
                />
                <span>Mantener sesión iniciada</span>
            </label>
        </div>

        <x-ui.button
            type="submit"
            variant="primary"
            class="w-full"
            wire:loading.attr="disabled"
            wire:target="authenticate"
        >
            <span wire:loading.remove wire:target="authenticate">Iniciar sesión</span>
            <span wire:loading.inline-flex wire:target="authenticate" class="items-center gap-2">
                <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                </svg>
                Verificando acceso...
            </span>
        </x-ui.button>
    </form>

    <p class="mt-6 border-t border-border-subtle pt-4 text-center text-xs text-ink-muted">
        ¿Problemas para ingresar? Contacta al administrador del sistema.
    </p>
</div>
