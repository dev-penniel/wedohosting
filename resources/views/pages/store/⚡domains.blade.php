<?php

use App\Models\Product;
use App\Models\TldPrice;
use App\Services\Registrar\RegistrarManager;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::store')] #[Title('Domain search')] class extends Component
{
    public string $search = '';

    public array $results = [];

    public bool $searched = false;

    public function mount(): void
    {
        if (request()->filled('domain')) {
            $this->search = (string) request('domain');
            $this->searchDomain(app(RegistrarManager::class));
        }
    }

    public function searchDomain(RegistrarManager $registrars): void
    {
        $term = strtolower(trim($this->search));
        $term = preg_replace('/\.[a-z]{2,}$/', '', $term);
        $term = preg_replace('/[^a-z0-9\-]/', '', $term);

        $this->validate(['search' => 'required|min:2|max:63'], ['search.required' => 'Enter a domain name to search.']);

        $this->results = $registrars->search($term);
        $this->searched = true;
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
                <button type="submit" class="wedo-btn-primary h-12 shrink-0 px-6">
                    <span wire:loading.remove wire:target="searchDomain">Search domains</span>
                    <span wire:loading wire:target="searchDomain">Searching…</span>
                </button>
            </form>
            @error('search') <p class="mt-2 text-sm text-red-400">{{ $message }}</p> @enderror
        </div>
    </section>

    <section class="mx-auto max-w-5xl px-4 py-10 sm:px-6">
        @if ($searched)
            <div class="wedo-card overflow-hidden">
                <div class="border-b border-ink-100 px-5 py-4">
                    <h2 class="text-sm font-semibold text-ink-900">Results for “{{ $search }}”</h2>
                </div>
                <div class="divide-y divide-ink-100">
                    @foreach ($results as $result)
                        <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="text-sm font-semibold text-ink-900">{{ $result['domain'] }}</p>
                                <p class="text-xs {{ $result['available'] ? 'text-emerald-600' : 'text-red-500' }}">
                                    {{ $result['available'] ? 'Available now' : 'Already registered' }}
                                </p>
                            </div>
                            <div class="flex items-center gap-4">
                                <div class="text-right">
                                    <p class="text-sm font-bold text-ink-900">{{ wedo_money($result['register_price']) }}<span class="text-xs font-normal text-ink-400">/yr</span></p>
                                    <p class="text-[11px] text-ink-400">Renews at {{ wedo_money($result['renew_price']) }}</p>
                                </div>
                                @if ($result['available'])
                                    <a href="{{ route('store.domains', ['domain' => $result['domain']]) }}" class="wedo-btn-primary wedo-btn-sm">Register</a>
                                @else
                                    <span class="wedo-badge border-ink-200 bg-ink-50 text-ink-500">Taken</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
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
