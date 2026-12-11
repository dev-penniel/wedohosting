@props([
    'label' => '',
    'value' => '',
    'icon' => 'chart',
    'hint' => null,
    'trend' => null,
    'trendUp' => true,
])

<div class="wedo-card p-5">
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-ink-400">{{ $label }}</p>
            <p class="mt-2 text-2xl font-bold tracking-tight text-ink-900">{{ $value }}</p>
        </div>
        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-wedo-50 text-wedo-600">
            <x-icon :name="$icon" class="size-5" />
        </span>
    </div>
    @if ($hint || $trend)
        <div class="mt-3 flex items-center gap-1.5 text-xs">
            @if ($trend)
                <span class="{{ $trendUp ? 'text-emerald-600' : 'text-red-600' }} font-semibold">{{ $trend }}</span>
            @endif
            @if ($hint)
                <span class="text-ink-400">{{ $hint }}</span>
            @endif
        </div>
    @endif
</div>
