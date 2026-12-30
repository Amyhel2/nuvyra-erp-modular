@php
    $menuSections = app(\App\Core\Navigation\ModuleMenuRegistry::class)->sections();
    $user = auth()->user();
    $companyName = config('app.company_name') ?: null;
    $userInitials = collect(explode(' ', trim($user?->name ?? 'U')))
        ->filter()
        ->take(2)
        ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) && $title ? $title . ' — ' . config('app.name', 'NUVYRA ERP') : config('app.name', 'NUVYRA ERP') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body
        class="min-h-screen bg-canvas antialiased text-ink"
        x-data="{
            collapsed: localStorage.getItem('nuvyra_sidebar_collapsed') === 'true',
            mobileOpen: false,
            userMenuOpen: false,
            toggleSidebar() {
                this.collapsed = !this.collapsed;
                localStorage.setItem('nuvyra_sidebar_collapsed', this.collapsed);
            }
        }"
    >
        <div class="flex min-h-screen">
            {{-- Backdrop móvil --}}
            <div
                x-cloak
                x-show="mobileOpen"
                x-transition.opacity
                @click="mobileOpen = false"
                class="fixed inset-0 z-30 bg-slate-900/40 lg:hidden"
                aria-hidden="true"
            ></div>

            {{-- Sidebar lateral colapsable --}}
            <aside
                :class="[
                    collapsed ? 'lg:w-[72px]' : 'lg:w-64',
                    mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'
                ]"
                class="fixed inset-y-0 left-0 z-40 flex w-64 shrink-0 flex-col bg-sidebar text-slate-200 transition-all duration-200 lg:sticky lg:top-0 lg:h-screen"
                aria-label="Navegación principal"
            >
                {{-- Cabecera del sidebar --}}
                <div class="flex h-16 items-center justify-between border-b border-white/10 px-4">
                    <a href="{{ route('dashboard') }}" class="min-w-0 overflow-hidden" :title="collapsed ? '{{ config('app.name', 'NUVYRA ERP') }}' : ''">
                        <span x-show="!collapsed" class="block">
                            <x-ui.brand-mark variant="light" :subtitle="$companyName ?? 'ERP Modular'" />
                        </span>
                        <span x-cloak x-show="collapsed" class="hidden lg:flex lg:justify-center">
                            <x-ui.brand-mark variant="light" :compact="true" />
                        </span>
                    </a>

                    <button
                        type="button"
                        @click="mobileOpen = false"
                        class="rounded-md p-1.5 text-slate-300 hover:bg-sidebar-hover hover:text-white lg:hidden"
                        aria-label="Cerrar menú"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 6 6 18" />
                            <path d="m6 6 12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Secciones del menú --}}
                <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-5">
                    @foreach ($menuSections as $section)
                        <div>
                            <p
                                x-show="!collapsed"
                                class="mb-2 px-2.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400"
                            >
                                {{ $section['label'] }}
                            </p>
                            <div x-cloak x-show="collapsed" class="mb-2 hidden border-t border-white/10 lg:block"></div>

                            <ul class="space-y-1">
                                @foreach ($section['items'] as $item)
                                    <li>
                                        @if ($item['enabled'] && $item['route'])
                                            <a
                                                href="{{ $item['route'] }}"
                                                :title="collapsed ? '{{ $item['label'] }}' : ''"
                                                class="flex items-center gap-3 rounded-lg px-2.5 py-2 text-sm font-medium transition-colors {{ $item['active'] ? 'bg-white/12 text-white' : 'text-slate-300 hover:bg-sidebar-hover hover:text-white' }}"
                                                :class="collapsed ? 'lg:justify-center' : ''"
                                            >
                                                @include('layouts.partials.nav-icon', ['icon' => $item['icon']])
                                                <span x-show="!collapsed" class="truncate">{{ $item['label'] }}</span>
                                            </a>
                                        @else
                                            <div
                                                :title="collapsed ? '{{ $item['label'] }} (Próximamente)' : 'Módulo pendiente de activación'"
                                                class="flex cursor-not-allowed items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-sm text-slate-400/80"
                                                :class="collapsed ? 'lg:justify-center' : ''"
                                                aria-disabled="true"
                                            >
                                                <span class="flex min-w-0 items-center gap-3">
                                                    @include('layouts.partials.nav-icon', ['icon' => $item['icon']])
                                                    <span x-show="!collapsed" class="truncate">{{ $item['label'] }}</span>
                                                </span>
                                                @if (! empty($item['badge']))
                                                    <span x-show="!collapsed" class="shrink-0 rounded bg-white/8 px-1.5 py-0.5 text-[10px] font-medium text-slate-400">
                                                        {{ $item['badge'] }}
                                                    </span>
                                                @endif
                                            </div>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </nav>

                {{-- Pie: botón colapsar (desktop) --}}
                <div class="hidden border-t border-white/10 p-3 lg:block">
                    <button
                        type="button"
                        @click="toggleSidebar()"
                        class="flex w-full items-center gap-3 rounded-lg px-2.5 py-2 text-xs font-medium text-slate-300 transition-colors hover:bg-sidebar-hover hover:text-white"
                        :class="collapsed ? 'justify-center' : ''"
                        :aria-label="collapsed ? 'Expandir menú lateral' : 'Colapsar menú lateral'"
                    >
                        <svg
                            class="h-4 w-4 shrink-0 transition-transform duration-200"
                            :class="collapsed ? 'rotate-180' : ''"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path d="m15 18-6-6 6-6" />
                        </svg>
                        <span x-show="!collapsed" class="truncate">Contraer menú</span>
                    </button>
                </div>
            </aside>

            {{-- Contenedor principal --}}
            <div class="flex min-w-0 flex-1 flex-col">
                {{-- Topbar --}}
                <header class="sticky top-0 z-20 flex h-16 shrink-0 items-center justify-between gap-4 border-b border-border-subtle bg-surface px-4 sm:px-6 lg:px-8">
                    <div class="flex min-w-0 items-center gap-3">
                        <button
                            type="button"
                            @click="mobileOpen = true"
                            class="rounded-lg p-2 text-ink-muted hover:bg-primary-soft hover:text-ink lg:hidden"
                            aria-label="Abrir menú"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M4 6h16" />
                                <path d="M4 12h16" />
                                <path d="M4 18h16" />
                            </svg>
                        </button>

                        <nav class="flex min-w-0 items-center gap-2 text-sm" aria-label="Breadcrumb">
                            <span class="hidden text-ink-muted sm:inline">{{ config('app.name', 'NUVYRA ERP') }}</span>
                            <span class="hidden text-border-strong sm:inline" aria-hidden="true">/</span>
                            <span class="truncate font-semibold text-ink">{{ $title ?? 'Inicio' }}</span>
                        </nav>
                    </div>

                    <div class="flex items-center gap-3 sm:gap-4">
                        <span class="hidden items-center gap-1.5 rounded-md border border-border-subtle bg-canvas/60 px-2.5 py-1 text-xs font-medium text-ink-muted md:inline-flex">
                            <span class="h-1.5 w-1.5 rounded-full {{ $companyName ? 'bg-success' : 'bg-border-strong' }}" aria-hidden="true"></span>
                            {{ $companyName ?? 'Sin empresa configurada' }}
                        </span>

                        {{-- Menú de usuario --}}
                        <div class="relative" @click.outside="userMenuOpen = false">
                            <button
                                type="button"
                                @click="userMenuOpen = !userMenuOpen"
                                class="flex items-center gap-2.5 rounded-lg border border-transparent px-2 py-1.5 text-left transition-colors hover:border-border-subtle hover:bg-primary-soft/60"
                                :aria-expanded="userMenuOpen"
                                aria-haspopup="menu"
                            >
                                <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-primary text-xs font-semibold text-white">
                                    {{ $userInitials }}
                                </span>
                                <span class="hidden min-w-0 leading-tight sm:block">
                                    <span class="block max-w-[160px] truncate text-sm font-medium text-ink">{{ $user?->name }}</span>
                                    <span class="block max-w-[160px] truncate text-[11px] text-ink-muted">{{ $user?->email }}</span>
                                </span>
                                <svg class="hidden h-4 w-4 text-ink-muted sm:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="m6 9 6 6 6-6" />
                                </svg>
                            </button>

                            <div
                                x-cloak
                                x-show="userMenuOpen"
                                x-transition
                                role="menu"
                                class="absolute right-0 mt-2 w-60 rounded-xl border border-border-subtle bg-surface-elevated p-1.5 shadow-md"
                            >
                                <div class="border-b border-border-subtle px-3 py-2 sm:hidden">
                                    <p class="truncate text-sm font-medium text-ink">{{ $user?->name }}</p>
                                    <p class="truncate text-xs text-ink-muted">{{ $user?->email }}</p>
                                </div>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button
                                        type="submit"
                                        role="menuitem"
                                        class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-error transition-colors hover:bg-red-50"
                                    >
                                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                                            <polyline points="16 17 21 12 16 7" />
                                            <line x1="21" x2="9" y1="12" y2="12" />
                                        </svg>
                                        Cerrar sesión
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </header>

                {{-- Contenido principal --}}
                <main class="flex-1 p-5 sm:p-6 lg:p-8">
                    {{ $slot }}
                </main>
            </div>
        </div>

        @livewireScripts
    </body>
</html>
