@props(['type' => 'info', 'title' => null])

@php
    $styles = match ($type) {
        'success' => ['border-emerald-200 bg-emerald-50 text-emerald-800', 'check', 'text-emerald-600'],
        'error' => ['border-red-200 bg-red-50 text-red-800', 'alert', 'text-red-600'],
        'warning' => ['border-amber-200 bg-amber-50 text-amber-800', 'alert', 'text-amber-600'],
        default => ['border-sky-200 bg-sky-50 text-sky-800', 'info', 'text-sky-600'],
    };
@endphp

<div {{ $attributes->merge(['class' => 'flex items-start gap-3 rounded-xl border px-4 py-3 text-sm '.$styles[0]]) }} role="alert">
    <x-icon :name="$styles[1]" class="mt-0.5 size-4 shrink-0 {{ $styles[2] }}" />
    <div>
        @if ($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif
        <div class="{{ $title ? 'mt-0.5' : '' }}">{{ $slot }}</div>
    </div>
</div>
