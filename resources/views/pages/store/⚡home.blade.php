<?php

use App\Models\Product;
use App\Models\Setting;
use App\Models\TldPrice;
use App\Services\Registrar\RegistrarManager;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::store')] #[Title('Fast, secure hosting for African businesses')] class extends Component
{
    public string $search = '';

    public array $results = [];

    public bool $searched = false;

    public bool $searchFailed = false;

    public function mount(): void
    {
        if (request()->filled('domain')) {
            $this->search = (string) request('domain');
            $this->searchDomain();
        }
    }

    protected function normaliseSearchTerm(): string
    {
        return app(RegistrarManager::class)->normaliseSearchInput($this->search);
    }

    public function searchDomain(RegistrarManager $registrars): void
    {
        $this->resetErrorBag('search');
        $this->searchFailed = false;

        $term = $this->normaliseSearchTerm();

        if ($term === '') {
            $this->addError('search', 'Enter a domain like yourbrand.com, or a name of 2 to 63 characters using letters, numbers or hyphens.');

            return;
        }

        try {
            $this->results = $registrars->search($term);
            $this->searched = true;
        } catch (\Throwable $e) {
            $this->results = [];
            $this->searched = false;
            $this->searchFailed = true;
            $this->addError('search', 'Domain search is temporarily unavailable. Please try again.');

            Log::error('Storefront domain search failed', [
                'term' => $term,
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);
        }
    }

    public function with(): array
    {
        return [
            'products' => Product::query()->where('active', true)->orderBy('sort_order')->orderBy('price')->get(),
            'tlds' => TldPrice::query()->where('active', true)->orderBy('tld')->get(),
            'company' => Setting::get('company_name', 'WEDO Hosting'),
        ];
    }
}; ?>

<div>
    {{-- Hero --}}
    <section class="relative overflow-hidden bg-ink-950 text-white">
        <div class="pointer-events-none absolute -right-32 -top-32 size-[500px] rounded-full bg-wedo-500/20 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-40 left-1/3 size-[400px] rounded-full bg-wedo-600/10 blur-3xl"></div>

        <div class="relative mx-auto grid max-w-7xl gap-12 px-4 py-16 sm:px-6 lg:grid-cols-2 lg:items-center lg:py-24">
            <div>
                <span class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-wedo-300">
                    <span class="size-1.5 rounded-full bg-wedo-400"></span> WEDO Hosting &amp; Domains
                </span>
                <h1 class="mt-5 text-4xl font-extrabold leading-[1.05] tracking-tight sm:text-5xl lg:text-6xl">
                    Hosting that <span class="text-wedo-500">works</span><br>as hard as you do.
                </h1>
                <p class="mt-5 max-w-lg text-base leading-relaxed text-ink-300">
                    Blazing-fast cPanel hosting, secure domains and human support — built for businesses
                    that need to stay online, every single day.
                </p>

                <div class="mt-8 flex flex-wrap items-center gap-3">
                    <a href="{{ route('store.hosting') }}" class="wedo-btn-primary">
                        Explore hosting <x-icon name="arrow-right" class="size-4" />
                    </a>
                    <a href="#domain-search" class="wedo-btn border border-white/15 bg-white/5 text-white hover:bg-white/10">
                        <x-icon name="search" class="size-4" /> Find a domain
                    </a>
                </div>

                <div class="mt-10 grid max-w-lg grid-cols-3 gap-4 border-t border-white/10 pt-6">
                    <div><p class="text-xl font-bold">99.9%</p><p class="text-xs text-ink-400">Uptime SLA</p></div>
                    <div><p class="text-xl font-bold">24/7</p><p class="text-xs text-ink-400">Support</p></div>
                    <div><p class="text-xl font-bold">NVMe</p><p class="text-xs text-ink-400">Storage</p></div>
                </div>
            </div>

            {{-- Domain search card --}}
            <div id="domain-search" class="relative">
                <div class="rounded-3xl border border-white/10 bg-white p-6 text-ink-900 shadow-2xl sm:p-7">
                    <div class="flex items-center gap-2">
                        <span class="flex size-9 items-center justify-center rounded-xl bg-wedo-50 text-wedo-600">
                            <x-icon name="globe" class="size-5" />
                        </span>
                        <div>
                            <p class="text-sm font-bold">Find your perfect domain</p>
                            <p class="text-xs text-ink-500">Search across {{ $tlds->count() ?: 5 }} extensions</p>
                        </div>
                    </div>

                    <form wire:submit="searchDomain" class="mt-5 flex flex-col gap-2 sm:flex-row">
                        <input wire:model="search" type="text" placeholder="yourbrand" class="wedo-input" autocomplete="off">
                        <button type="submit" class="wedo-btn-primary shrink-0 disabled:cursor-not-allowed disabled:opacity-60" wire:loading.attr="disabled" wire:target="searchDomain">
                            <span wire:loading.remove wire:target="searchDomain">Search</span>
                            <span wire:loading wire:target="searchDomain">Searching…</span>
                        </button>
                    </form>
                    @error('search') <p class="mt-2 text-xs font-medium text-red-600">{{ $message }}</p> @enderror

                    @if ($searchFailed)
                        <p class="mt-3 rounded-xl border border-red-100 bg-red-50 px-3.5 py-2.5 text-xs text-red-700">Domain search is temporarily unavailable. Please try again.</p>
                    @endif

                    @if ($searched && count($results))
                        @php
                            $primary = $results[0];
                            $suggestions = array_slice($results, 1, 4);
                            $isAvailable = $primary['available'] ?? null;
                            $hasPrice = $primary['register_price'] !== null;
                        @endphp
                        <div class="mt-5 space-y-3">
                            <div class="rounded-xl border border-wedo-300 bg-wedo-50/50 px-3.5 py-3">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-bold text-ink-900">{{ $primary['domain'] }}</p>
                                        @if ($isAvailable === true)
                                            <p class="text-[11px] text-emerald-600">Available</p>
                                        @elseif ($isAvailable === false)
                                            <p class="text-[11px] text-red-500">Taken — already registered</p>
                                        @else
                                            <p class="text-[11px] text-amber-600">Could not verify availability</p>
                                        @endif
                                    </div>
                                    <div class="flex shrink-0 items-center gap-2">
                                        @if ($hasPrice)
                                            <span class="text-sm font-semibold">{{ wedo_money($primary['register_price']) }}</span>
                                        @else
                                            <span class="text-[11px] text-ink-400">Pricing unavailable</span>
                                        @endif
                                        @if ($isAvailable === true && $hasPrice)
                                            <a href="{{ route('store.domain-checkout', $primary['domain']) }}" class="wedo-btn-dark wedo-btn-sm">Buy</a>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            @if (count($suggestions))
                                <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-ink-400">Alternative suggestions</p>
                                <div class="max-h-48 space-y-2 overflow-y-auto pr-1">
                                    @foreach ($suggestions as $result)
                                        @php
                                            $isAvailable = $result['available'] ?? null;
                                            $hasPrice = $result['register_price'] !== null;
                                        @endphp
                                        <div class="flex items-center justify-between gap-3 rounded-xl border border-ink-100 px-3.5 py-2.5">
                                            <div class="min-w-0">
                                                <p class="truncate text-sm font-semibold text-ink-900">{{ $result['domain'] }}</p>
                                                @if ($isAvailable === true)
                                                    <p class="text-[11px] text-emerald-600">Available</p>
                                                @elseif ($isAvailable === false)
                                                    <p class="text-[11px] text-red-500">Taken</p>
                                                @else
                                                    <p class="text-[11px] text-amber-600">Could not verify availability</p>
                                                @endif
                                            </div>
                                            <div class="flex shrink-0 items-center gap-2">
                                                @if ($hasPrice)
                                                    <span class="text-sm font-semibold">{{ wedo_money($result['register_price']) }}</span>
                                                @else
                                                    <span class="text-[11px] text-ink-400">Pricing unavailable</span>
                                                @endif
                                                @if ($isAvailable === true && $hasPrice)
                                                    <a href="{{ route('store.domain-checkout', $result['domain']) }}" class="wedo-btn-dark wedo-btn-sm">Buy</a>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @elseif (! $searched && ! $searchFailed)
                        <div class="mt-5 flex flex-wrap gap-2">
                            @foreach (['.com', '.ng', '.io', '.net', '.org'] as $tld)
                                <span class="rounded-full bg-ink-50 px-2.5 py-1 text-[11px] font-semibold text-ink-500">{{ $tld }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>

    {{-- Value props --}}
    <section class="mx-auto max-w-7xl px-4 py-14 sm:px-6">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([
                ['icon' => 'server', 'title' => 'NVMe Performance', 'text' => 'LiteSpeed servers tuned for speed and reliability.'],
                ['icon' => 'shield', 'title' => 'Free SSL & Backups', 'text' => 'Every plan includes SSL, daily backups and malware protection.'],
                ['icon' => 'lifebuoy', 'title' => 'Real Human Support', 'text' => 'Talk to engineers, not scripts. 24/7 ticket support.'],
                ['icon' => 'globe', 'title' => 'Domains Made Simple', 'text' => 'Register, transfer and manage DNS from one dashboard.'],
            ] as $feature)
                <div class="wedo-card p-5">
                    <span class="flex size-10 items-center justify-center rounded-xl bg-wedo-50 text-wedo-600">
                        <x-icon :name="$feature['icon']" class="size-5" />
                    </span>
                    <h3 class="mt-4 text-sm font-semibold text-ink-900">{{ $feature['title'] }}</h3>
                    <p class="mt-1 text-sm leading-relaxed text-ink-500">{{ $feature['text'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Plans --}}
    <section class="bg-white py-16">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-wedo-600">Hosting plans</p>
                    <h2 class="mt-1 text-3xl font-bold tracking-tight text-ink-900">Pick a plan that fits</h2>
                    <p class="mt-2 max-w-xl text-sm text-ink-500">Scale up or down at any time. Every plan includes a free SSL certificate and a 30-day money-back guarantee.</p>
                </div>
                <a href="{{ route('store.hosting') }}" class="wedo-btn-secondary">Compare all plans <x-icon name="arrow-right" class="size-4" /></a>
            </div>

            <div class="mt-8 grid gap-5 md:grid-cols-3">
                @forelse ($products as $product)
                    <div class="relative flex flex-col rounded-2xl border {{ $product->featured ? 'border-wedo-500 shadow-lg shadow-wedo-500/10' : 'border-ink-200' }} bg-white p-6">
                        @if ($product->featured)
                            <span class="absolute -top-3 left-6 rounded-full bg-wedo-500 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">Most popular</span>
                        @endif
                        <p class="text-xs font-semibold uppercase tracking-[0.12em] text-ink-400">{{ $product->typeLabel() }}</p>
                        <h3 class="mt-1 text-lg font-bold text-ink-900">{{ $product->name }}</h3>
                        <p class="mt-1 line-clamp-2 text-sm text-ink-500">{{ $product->description }}</p>
                        <p class="mt-5">
                            <span class="text-3xl font-extrabold tracking-tight text-ink-900">{{ wedo_money((float) $product->price) }}</span>
                            <span class="text-sm text-ink-400">/{{ \App\Models\BillingCycle::label($product->billing_cycle) === 'Monthly' ? 'mo' : strtolower(\App\Models\BillingCycle::label($product->billing_cycle)) }}</span>
                        </p>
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
                        <x-empty-state icon="box" title="No hosting plans yet" description="Plans will appear here as soon as they are published." />
                    </div>
                @endforelse
            </div>
        </div>
    </section>

    {{-- CTA --}}
    <section class="mx-auto max-w-7xl px-4 py-16 sm:px-6">
        <div class="overflow-hidden rounded-3xl bg-ink-950 px-6 py-12 text-center text-white sm:px-12">
            <h2 class="text-3xl font-bold tracking-tight">Ready to launch?</h2>
            <p class="mx-auto mt-3 max-w-xl text-sm text-ink-300">Create your account in minutes and deploy your first website today.</p>
            <div class="mt-6 flex justify-center gap-3">
                <a href="{{ route('store.hosting') }}" class="wedo-btn-primary">View hosting plans</a>
                <a href="{{ route('register') }}" class="wedo-btn border border-white/15 bg-white/5 text-white hover:bg-white/10">Create account</a>
            </div>
        </div>
    </section>
</div>
