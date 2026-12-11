@props(['name' => 'panel', 'title' => null, 'subtitle' => null])

<section {{ $attributes->merge(['class' => 'wedo-card overflow-hidden']) }}>
    @if ($title || isset($actions))
        <header class="flex flex-col gap-2 border-b border-ink-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                @if ($title)
                    <h2 class="text-sm font-semibold text-ink-900">{{ $title }}</h2>
                @endif
                @if ($subtitle)
                    <p class="mt-0.5 text-xs text-ink-500">{{ $subtitle }}</p>
                @endif
            </div>
            @if (isset($actions) && $actions->isNotEmpty())
                <div class="flex items-center gap-2">{{ $actions }}</div>
            @endif
        </header>
    @endif
    {{ $slot }}
</section>
