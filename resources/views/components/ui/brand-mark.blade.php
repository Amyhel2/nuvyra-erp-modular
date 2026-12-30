@props([
    'variant' => 'dark', // 'dark' | 'light'
    'compact' => false,
    'subtitle' => null,
])

@php
    $textColor = $variant === 'light' ? 'text-white' : 'text-ink';
    $mutedColor = $variant === 'light' ? 'text-slate-300' : 'text-ink-muted';
    $markBg = $variant === 'light' ? 'bg-white/10 border-white/15 text-white' : 'bg-primary text-white border-primary';
@endphp

<div {{ $attributes->merge(['class' => 'inline-flex items-center gap-3']) }}>
    <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border {{ $markBg }}" aria-hidden="true">
        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
            <path d="M5 19V5l7 7 7-7v14" />
            <path d="M5 19h14" opacity="0.55" />
        </svg>
    </span>

    @unless ($compact)
        <div class="min-w-0 leading-tight">
            <div class="truncate text-sm font-semibold tracking-wide {{ $textColor }}">
                {{ config('app.name', 'NUVYRA ERP') }}
            </div>
            @if ($subtitle)
                <div class="truncate text-xs {{ $mutedColor }}">
                    {{ $subtitle }}
                </div>
            @endif
        </div>
    @endunless
</div>
