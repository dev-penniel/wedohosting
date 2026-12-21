<?php

use App\Models\Product;
use App\Models\TldPrice;
use App\Services\Registrar\RegistrarManager;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::store')] #[Title('Domain search')] class extends Component
{
    public string $search = '';

    public array $results = [];

    public bool $searched = false;

    public bool $searchFailed = false;

    public function mount(): void
    {
        if (request()->filled('domain')) {
            $this->search = (string) request('domain');
            $this->searchDomain(app(RegistrarManager::class));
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
            'tlds' => TldPrice::query()->where('active', true)->orderBy('tld')->get(),
            'products' => Product::query()->where('active', true)->orderBy('price')->take(3)->get(),
        ];
    }
}; ?>

<div>
    <section class="bg-ink-950 text-white">
        <div class="mx-auto max-w-4xl px-4 py-16 text-center sm:px-6">
            <h1 class="text-4xl font-extrabold tracking-tight sm:text-5xl">Your name. Your domain.</h1>
            <p class="mx-auto mt-3 max-w-xl text-sm text-ink-300">Search, register and manage domains with free privacy protection and full DNS control.</p>

            <form wire:submit="searchDomain" class="mx-auto mt-8 flex max-w-xl flex-col gap-2 sm:flex-row">
                <input wire:model="search" type="text" placeholder="Enter your domain name" class="wedo-input h-12 text-base" autocomplete="off">
                <button type="submit" class="wedo-btn-primary h-12 shrink-0 px-6 disabled:cursor-not-allowed disabled:opacity-60" wire:loading.attr="disabled" wire:target="searchDomain">
                    <span wire:loading.remove wire:target="searchDomain">Search domains</span>
                    <span wire:loading wire:target="searchDomain">Searching…</span>
                </button>
            </form>
            @error('search') <p class="mt-2 text-sm text-red-400">{{ $message }}</p> @enderror
        </div>
    </section>

    <section class="mx-auto max-w-5xl px-4 py-10 sm:px-6">
        @if ($searchFailed)
            <x-alert type="error" class="mb-6">Domain search is temporarily unavailable. Please try again.</x-alert>
        @endif

        @if ($searched && count($results))
            @php
                $primary = $results[0];
                $suggestions = array_slice($results, 1, 4);
            @endphp
            <div class="wedo-card overflow-hidden">
                <div class="border-b border-ink-100 px-5 py-4">
                    <h2 class="text-sm font-semibold text-ink-900">Results for “{{ $primary['domain'] }}”</h2>
                </div>
                <div class="divide-y divide-ink-100">
                    @php
                        $isAvailable = $primary['available'] ?? null;
                        $hasPrice = $primary['register_price'] !== null;
                    @endphp
                    <div class="flex flex-col gap-3 bg-wedo-50/40 px-5 py-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-base font-bold text-ink-900">{{ $primary['domain'] }}</p>
                            @if ($isAvailable === true)
                                <p class="text-xs text-emerald-600">Available now</p>
                            @elseif ($isAvailable === false)
                                <p class="text-xs text-red-500">Already registered</p>
                            @else
                                <p class="text-xs text-amber-600">Could not verify availability</p>
                                @if (! empty($primary['message']))
                                    <p class="mt-0.5 text-[11px] text-ink-500">{{ $primary['message'] }}</p>
                                @endif
                            @endif
                        </div>
                        <div class="flex items-center gap-4">
                            <div class="text-right">
                                @if ($hasPrice)
                                    <p class="text-sm font-bold text-ink-900">{{ wedo_money($primary['register_price']) }}<span class="text-xs font-normal text-ink-400">/yr</span></p>
                                    <p class="text-[11px] text-ink-400">Renews at {{ wedo_money($primary['renew_price']) }}</p>
                                @else
                                    <p class="text-xs text-ink-400">Pricing unavailable</p>
                                @endif
                            </div>
                            @if ($isAvailable === true && $hasPrice)
                                <a href="{{ route('store.domain-checkout', $primary['domain']) }}" class="wedo-btn-primary wedo-btn-sm">Register</a>
                            @elseif ($isAvailable === false)
                                <span class="wedo-badge border-ink-200 bg-ink-50 text-ink-500">Taken</span>
                            @elseif ($isAvailable === true)
                                <span class="wedo-badge border-amber-200 bg-amber-50 text-amber-700">Pricing unavailable</span>
                            @else
                                <span class="wedo-badge border-amber-200 bg-amber-50 text-amber-700">Retry search</span>
                            @endif
                        </div>
                    </div>

                    @if (count($suggestions))
                        <div class="bg-ink-50/50 px-5 py-2">
                            <h3 class="text-[11px] font-semibold uppercase tracking-wide text-ink-400">Alternative suggestions</h3>
                        </div>
                        @foreach ($suggestions as $result)
                            @php
                                $isAvailable = $result['available'] ?? null;
                                $hasPrice = $result['register_price'] !== null;
                            @endphp
                            <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p class="text-sm font-semibold text-ink-900">{{ $result['domain'] }}</p>
                                    @if ($isAvailable === true)
                                        <p class="text-xs text-emerald-600">Available now</p>
                                    @elseif ($isAvailable === false)
                                        <p class="text-xs text-red-500">Already registered</p>
                                    @else
                                        <p class="text-xs text-amber-600">Could not verify availability</p>
                                        @if (! empty($result['message']))
                                            <p class="mt-0.5 text-[11px] text-ink-500">{{ $result['message'] }}</p>
                                        @endif
                                    @endif
                                </div>
                                <div class="flex items-center gap-4">
                                    <div class="text-right">
                                        @if ($hasPrice)
                                            <p class="text-sm font-bold text-ink-900">{{ wedo_money($result['register_price']) }}<span class="text-xs font-normal text-ink-400">/yr</span></p>
                                            <p class="text-[11px] text-ink-400">Renews at {{ wedo_money($result['renew_price']) }}</p>
                                        @else
                                            <p class="text-xs text-ink-400">Pricing unavailable</p>
                                        @endif
                                    </div>
                                    @if ($isAvailable === true && $hasPrice)
                                        <a href="{{ route('store.domain-checkout', $result['domain']) }}" class="wedo-btn-primary wedo-btn-sm">Register</a>
                                    @elseif ($isAvailable === false)
                                        <span class="wedo-badge border-ink-200 bg-ink-50 text-ink-500">Taken</span>
                                    @elseif ($isAvailable === true)
                                        <span class="wedo-badge border-amber-200 bg-amber-50 text-amber-700">Pricing unavailable</span>
                                    @else
                                        <span class="wedo-badge border-amber-200 bg-amber-50 text-amber-700">Retry search</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>
        @endif

        <div class="mt-10 grid gap-8 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <h2 class="text-lg font-bold text-ink-900">Domain pricing</h2>
                <p class="mt-1 text-sm text-ink-500">Transparent pricing with free WHOIS privacy on supported extensions.</p>
                <div class="wedo-card mt-4 overflow-hidden">
                    <table class="wedo-table">
                        <thead>
                            <tr><th>Extension</th><th>Register</th><th>Renew</th><th>Transfer</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($tlds as $tld)
                                <tr>
                                    <td class="font-semibold text-ink-900">.{{ ltrim($tld->tld, '.') }}</td>
                                    <td>{{ wedo_money($tld->retailPrice('register')) }}</td>
                                    <td>{{ wedo_money($tld->retailPrice('renew')) }}</td>
                                    <td>{{ wedo_money($tld->retailPrice('transfer')) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-ink-400">Pricing has not been configured yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div>
                <div class="wedo-card p-5">
                    <h3 class="text-sm font-bold text-ink-900">Need a website too?</h3>
                    <p class="mt-1 text-sm text-ink-500">Bundle your domain with a WEDO hosting plan.</p>
                    <div class="mt-4 space-y-2">
                        @foreach ($products as $product)
                            <a href="{{ route('store.checkout', $product->slug) }}" class="flex items-center justify-between rounded-xl border border-ink-100 px-3.5 py-2.5 text-sm hover:border-wedo-300 hover:bg-wedo-50/40">
                                <span class="font-medium text-ink-700">{{ $product->name }}</span>
                                <span class="font-bold text-ink-900">{{ wedo_money((float) $product->price) }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>
