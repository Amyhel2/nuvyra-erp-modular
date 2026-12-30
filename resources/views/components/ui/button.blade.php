@props([
    'variant' => 'primary', // 'primary' | 'secondary' | 'ghost'
    'type' => 'button',
])

@php
    $variantClasses = match ($variant) {
        'secondary' => 'bg-surface-elevated text-ink border border-border-strong hover:bg-primary-soft/60',
        'ghost' => 'bg-transparent text-ink-muted hover:text-ink hover:bg-primary-soft/60 border border-transparent',
        default => 'bg-primary text-white border border-primary hover:bg-primary-hover',
    };
@endphp

<button
    type="{{ $type }}"
    {{ $attributes->merge([
        'class' => "inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-medium transition-colors duration-150 disabled:cursor-not-allowed disabled:opacity-60 {$variantClasses}",
    ]) }}
>
    {{ $slot }}
</button>
