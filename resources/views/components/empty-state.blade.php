@props([
    'title' => 'Nothing here yet',
    'description' => null,
    'icon' => 'box',
])

<div class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-ink-200 bg-ink-50/40 px-6 py-14 text-center">
    <span class="flex size-12 items-center justify-center rounded-2xl bg-white text-ink-400 shadow-sm ring-1 ring-ink-200/70">
        <x-icon :name="$icon" class="size-6" />
    </span>
    <h3 class="mt-4 text-sm font-semibold text-ink-900">{{ $title }}</h3>
    @if ($description)
        <p class="mt-1 max-w-sm text-sm text-ink-500">{{ $description }}</p>
    @endif
    @if (isset($action) && $action->isNotEmpty())
        <div class="mt-5">{{ $action }}</div>
    @endif
</div>
