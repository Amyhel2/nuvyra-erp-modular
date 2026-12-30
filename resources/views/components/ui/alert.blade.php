@props([
    'type' => 'info', // 'error' | 'success' | 'warning' | 'info'
])

@php
    $styles = match ($type) {
        'error' => 'bg-red-50 border-red-200 text-[#7F2424]',
        'success' => 'bg-emerald-50 border-emerald-200 text-[#17523E]',
        'warning' => 'bg-amber-50 border-amber-200 text-[#734D00]',
        default => 'bg-primary-soft border-border-subtle text-primary',
    };

    $iconColor = match ($type) {
        'error' => 'text-error',
        'success' => 'text-success',
        'warning' => 'text-warning',
        default => 'text-info',
    };
@endphp

<div
    role="alert"
    {{ $attributes->merge(['class' => "flex items-start gap-2.5 rounded-lg border px-3.5 py-3 text-sm leading-snug {$styles}"]) }}
>
    <svg class="mt-0.5 h-4 w-4 shrink-0 {{ $iconColor }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        @if ($type === 'success')
            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
            <path d="m9 11 3 3L22 4" />
        @elseif ($type === 'error')
            <circle cx="12" cy="12" r="10" />
            <path d="m15 9-6 6" />
            <path d="m9 9 6 6" />
        @elseif ($type === 'warning')
            <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z" />
            <path d="M12 9v4" />
            <path d="M12 17h.01" />
        @else
            <circle cx="12" cy="12" r="10" />
            <path d="M12 16v-4" />
            <path d="M12 8h.01" />
        @endif
    </svg>
    <div class="min-w-0 flex-1">{{ $slot }}</div>
</div>
