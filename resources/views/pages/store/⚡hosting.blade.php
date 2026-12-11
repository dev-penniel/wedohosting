<?php

use App\Models\Product;
use App\Models\Setting;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::store')] #[Title('Hosting plans')] class extends Component
{
    public function with(): array
    {
        return [
            'products' => Product::query()->where('active', true)->orderBy('sort_order')->orderBy('price')->get(),
            'company' => Setting::get('company_name', 'WEDO Hosting'),
        ];
    }
}; ?>

<div>
    <section class="border-b border-ink-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:py-16">
            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-wedo-600">Hosting</p>
            <h1 class="mt-2 text-4xl font-extrabold tracking-tight text-ink-900">Simple plans, serious performance</h1>
            <p class="mt-3 max-w-2xl text-sm text-ink-500">
                All plans run on NVMe storage with LiteSpeed, free SSL and automated daily backups.
                Upgrade or downgrade whenever you need.
            </p>
        </div>
    </section>

    <section class="mx-auto max-w-7xl px-4 py-12 sm:px-6">
        <div class="grid gap-5 md:grid-cols-3">
            @forelse ($products as $product)
                <div class="relative flex flex-col rounded-2xl border {{ $product->featured ? 'border-wedo-500 shadow-lg shadow-wedo-500/10' : 'border-ink-200' }} bg-white p-6">
                    @if ($product->featured)
                        <span class="absolute -top-3 left-6 rounded-full bg-wedo-500 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">Most popular</span>
                    @endif
                    <p class="text-xs font-semibold uppercase tracking-[0.12em] text-ink-400">{{ $product->typeLabel() }}</p>
                    <h2 class="mt-1 text-lg font-bold text-ink-900">{{ $product->name }}</h2>
                    <p class="mt-1 text-sm text-ink-500">{{ $product->description }}</p>

                    <div class="mt-5 space-y-2">
                        @foreach ($product->prices->where('active', true)->sortBy(fn ($p) => \App\Models\BillingCycle::months($p->cycle)) as $price)
                            <div class="flex items-center justify-between rounded-xl bg-ink-50 px-3.5 py-2.5">
                                <span class="text-sm font-medium text-ink-600">{{ \App\Models\BillingCycle::label($price->cycle) }}</span>
                                <span class="text-sm font-bold text-ink-900">{{ wedo_money((float) $price->price) }}</span>
                            </div>
                        @endforeach
                        @if ($product->prices->isEmpty())
                            <div class="flex items-center justify-between rounded-xl bg-ink-50 px-3.5 py-2.5">
                                <span class="text-sm font-medium text-ink-600">Monthly</span>
                                <span class="text-sm font-bold text-ink-900">{{ wedo_money((float) $product->price) }}</span>
                            </div>
                        @endif
                    </div>

                    <ul class="mt-5 flex-1 space-y-2">
                        @foreach (($product->features ?? ['Free SSL certificate', 'Daily backups', 'cPanel control panel', '24/7 support']) as $feature)
                            <li class="flex items-start gap-2 text-sm text-ink-600">
                                <x-icon name="check" class="mt-0.5 size-4 shrink-0 text-wedo-500" /> {{ $feature }}
                            </li>
                        @endforeach
                    </ul>

                    <a href="{{ route('store.checkout', $product->slug) }}" class="wedo-btn-primary mt-6 w-full justify-center">Order now</a>
                </div>
            @empty
                <div class="md:col-span-3">
                    <x-empty-state icon="box" title="No hosting plans published" description="Please check back soon." />
                </div>
            @endforelse
        </div>

        <div class="mt-12 grid gap-4 sm:grid-cols-3">
            <div class="wedo-card p-5"><x-icon name="shield" class="size-5 text-wedo-500" /><h3 class="mt-3 text-sm font-semibold">Free SSL</h3><p class="mt-1 text-sm text-ink-500">Every domain gets automatic HTTPS certificates.</p></div>
            <div class="wedo-card p-5"><x-icon name="refresh" class="size-5 text-wedo-500" /><h3 class="mt-3 text-sm font-semibold">Daily backups</h3><p class="mt-1 text-sm text-ink-500">Restore your files and databases in one click.</p></div>
            <div class="wedo-card p-5"><x-icon name="server" class="size-5 text-wedo-500" /><h3 class="mt-3 text-sm font-semibold">cPanel included</h3><p class="mt-1 text-sm text-ink-500">Email, databases, files and apps in one place.</p></div>
        </div>
    </section>
</div>
