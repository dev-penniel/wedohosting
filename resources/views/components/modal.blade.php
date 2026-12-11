@props(['title' => '', 'description' => null, 'open' => false, 'width' => 'max-w-lg'])

<div x-data="{ open: @js($open) }" @keydown.escape.window="open = false" {{ $attributes }}>
    @if (isset($trigger))
        <div @click="open = true">{{ $trigger }}</div>
    @endif

    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto p-4 sm:p-6">
        <div class="fixed inset-0 bg-ink-950/50 backdrop-blur-sm" @click="open = false" x-transition.opacity></div>

        <div class="relative z-10 w-full {{ $width }} animate-fade-up rounded-2xl border border-ink-200 bg-white shadow-2xl"
             x-show="open"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 translate-y-2"
             x-transition:enter-end="opacity-100 translate-y-0">
            <header class="flex items-start justify-between gap-4 border-b border-ink-100 px-5 py-4">
                <div>
                    <h2 class="text-base font-semibold text-ink-900">{{ $title }}</h2>
                    @if ($description)
                        <p class="mt-0.5 text-xs text-ink-500">{{ $description }}</p>
                    @endif
                </div>
                <button type="button" @click="open = false" class="rounded-lg p-1.5 text-ink-400 hover:bg-ink-100 hover:text-ink-700">
                    <x-icon name="x" class="size-5" />
                </button>
            </header>
            <div class="px-5 py-5">
                {{ $slot }}
            </div>
        </div>
    </div>
</div>
