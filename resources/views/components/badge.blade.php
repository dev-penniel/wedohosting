@props(['color' => 'zinc'])

@php
    $classes = match ($color) {
        'green' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
        'red' => 'border-red-200 bg-red-50 text-red-700',
        'amber' => 'border-amber-200 bg-amber-50 text-amber-700',
        'blue' => 'border-sky-200 bg-sky-50 text-sky-700',
        'orange' => 'border-wedo-200 bg-wedo-50 text-wedo-700',
        'purple' => 'border-violet-200 bg-violet-50 text-violet-700',
        default => 'border-ink-200 bg-ink-50 text-ink-600',
    };
@endphp

<span {{ $attributes->merge(['class' => 'wedo-badge '.$classes]) }}>{{ $slot }}</span>
