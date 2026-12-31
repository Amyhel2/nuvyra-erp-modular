@props([
    'name',
    'title' => '',
    'subtitle' => null,
    'maxWidth' => 'lg', // 'sm' | 'md' | 'lg' | 'xl' | '2xl'
])

@php
    $maxWidthClass = match ($maxWidth) {
        'sm' => 'max-w-sm',
        'md' => 'max-w-md',
        'xl' => 'max-w-2xl',
        '2xl' => 'max-w-4xl',
        default => 'max-w-lg',
    };
@endphp

<div
    x-data="{ open: @entangle($attributes->wire('model')) }"
    x-show="open"
    x-cloak
    x-on:keydown.escape.window="if (open) open = false"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6"
    role="dialog"
    aria-modal="true"
    aria-labelledby="modal-title-{{ $name }}"
>
    {{-- Backdrop --}}
    <div
        x-show="open"
        x-transition.opacity.duration.150ms
        @click="open = false"
        class="fixed inset-0 bg-slate-900/45 backdrop-blur-[1px]"
        aria-hidden="true"
    ></div>

    {{-- Panel --}}
    <div
        x-show="open"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 scale-95 translate-y-2"
        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
        x-transition:leave-end="opacity-0 scale-95 translate-y-2"
        class="relative z-10 flex max-h-[90vh] w-full {{ $maxWidthClass }} flex-col overflow-hidden rounded-xl border border-border-subtle bg-surface shadow-xl"
    >
        <div class="flex shrink-0 items-start justify-between gap-4 border-b border-border-subtle bg-surface-elevated px-6 py-4">
            <div class="min-w-0">
                <h2 id="modal-title-{{ $name }}" class="truncate text-base font-semibold text-ink">
                    {{ $title }}
                </h2>
                @if ($subtitle)
                    <p class="mt-0.5 text-xs text-ink-muted">{{ $subtitle }}</p>
                @endif
            </div>
            <button
                type="button"
                @click="open = false"
                class="rounded-md p-1 text-ink-muted transition-colors hover:bg-primary-soft hover:text-ink"
                aria-label="Cerrar ventana"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 6 6 18" />
                    <path d="m6 6 12 12" />
                </svg>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto px-6 py-5">
            {{ $slot }}
        </div>

        @if (isset($footer))
            <div class="flex shrink-0 items-center justify-end gap-2.5 border-t border-border-subtle bg-surface-elevated px-6 py-3.5">
                {{ $footer }}
            </div>
        @endif
    </div>
</div>
