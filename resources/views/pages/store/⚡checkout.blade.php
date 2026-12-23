<?php

use App\Jobs\SendTemplateEmailJob;
use App\Models\BillingCycle;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\Setting;
use App\Models\TldPrice;
use App\Models\User;
use App\Services\Billing\OrderService;
use App\Services\Billing\PaymentService;
use App\Services\Payments\GatewayManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::store')] #[Title('Checkout')] class extends Component
{
    public int $productId;

    public string $cycle = 'monthly';

    public bool $includeDomain = false;

    public string $domain = '';

    public string $firstName = '';

    public string $lastName = '';

    public string $email = '';

    public string $phone = '';

    public string $company = '';

    public string $address1 = '';

    public string $city = '';

    public string $state = '';

    public string $postcode = '';

    public string $country = 'ZA';

    public string $password = '';

    public ?int $gatewayId = null;

    public bool $agree = false;

    public function mount(string $slug): void
    {
        $product = Product::query()->where('slug', $slug)->where('active', true)->firstOrFail();

        $this->productId = $product->id;
        $this->cycle = $product->billing_cycle ?: 'monthly';

        if (auth()->check()) {
            $this->email = auth()->user()->email;

            if ($client = auth()->user()->client) {
                $this->firstName = $client->first_name;
                $this->lastName = $client->last_name;
                $this->phone = (string) $client->phone;
                $this->company = (string) $client->company;
                $this->address1 = (string) $client->address1;
                $this->city = (string) $client->city;
                $this->state = (string) $client->state;
                $this->postcode = (string) $client->postcode;
                $this->country = $client->country ?: 'ZA';
            }
        }
    }

    public function product(): Product
    {
        return Product::query()->findOrFail($this->productId);
    }

    public function currency(): string
    {
        $clientCurrency = auth()->check() ? auth()->user()->client?->currency : null;

        return strtoupper((string) ($clientCurrency ?: wedo_default_currency()));
    }

    public function cyclePrice(): float
    {
        $product = $this->product();
        $price = $product->prices()->where('cycle', $this->cycle)->where('active', true)->first();

        return (float) ($price->price ?? $product->price);
    }

    public function domainPrice(): float
    {
        if (! $this->includeDomain || ! str_contains($this->domain, '.')) {
            return 0;
        }

        $tld = strtolower(substr($this->domain, strrpos($this->domain, '.') + 1));
        $price = TldPrice::query()->where('tld', $tld)->where('active', true)->first();

        return (float) ($price?->retailPrice('register') ?? 0);
    }

    public function total(): float
    {
        $taxRate = (float) Setting::get('default_tax_rate', 0);
        $subtotal = $this->cyclePrice() + $this->domainPrice();

        return round($subtotal + ($subtotal * $taxRate / 100), 2);
    }

    public function placeOrder(OrderService $orders, PaymentService $payments, GatewayManager $gateways)
    {
        $rules = [
            'cycle' => ['required', Rule::in(array_keys(BillingCycle::CYCLES))],
            'firstName' => 'required|string|max:80',
            'lastName' => 'required|string|max:80',
            'email' => 'required|email|max:190',
            'phone' => 'required|string|max:40',
            'country' => 'required|string|size:2',
            'agree' => 'accepted',
            'gatewayId' => ['nullable', Rule::exists('payment_gateways', 'id')->where('active', true)],
        ];

        if (! auth()->check()) {
            $rules['password'] = 'required|string|min:8';
        }

        if ($this->includeDomain) {
            $rules['domain'] = ['required', 'string', 'max:190', 'regex:/^(?!-)[a-z0-9-]{1,63}(\.[a-z]{2,})+$/i'];
        }

        $this->validate($rules, [
            'domain.regex' => 'Enter a valid domain name, for example yourbrand.com.',
            'agree.accepted' => 'Please accept the terms of service to continue.',
        ]);

        if (! auth()->check() && User::query()->where('email', $this->email)->exists()) {
            $this->addError('email', 'An account already exists for this email. Please log in to continue.');

            return null;
        }

        $product = $this->product();
        $domainName = $this->includeDomain ? strtolower(trim($this->domain)) : null;

        [$order, $invoice, $client] = DB::transaction(function () use ($product, $domainName, $orders) {
            $user = auth()->user();

            if (! $user) {
                $user = User::create([
                    'name' => trim($this->firstName.' '.$this->lastName),
                    'email' => $this->email,
                    'password' => Hash::make($this->password),
                    'role' => User::ROLE_CLIENT,
                    'phone' => $this->phone,
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]);
            }

            $client = Client::query()->where('user_id', $user->id)->first()
                ?? Client::query()->where('email', $this->email)->first();

            if (! $client) {
                $client = Client::create([
                    'user_id' => $user->id,
                    'first_name' => $this->firstName,
                    'last_name' => $this->lastName,
                    'company' => $this->company ?: null,
                    'email' => $this->email,
                    'phone' => $this->phone,
                    'address1' => $this->address1 ?: null,
                    'city' => $this->city ?: null,
                    'state' => $this->state ?: null,
                    'postcode' => $this->postcode ?: null,
                    'country' => $this->country,
                    'currency' => $this->currency(),
                    'status' => Client::STATUS_ACTIVE,
                ]);
            } else {
                $client->update([
                    'user_id' => $client->user_id ?: $user->id,
                    'first_name' => $this->firstName,
                    'last_name' => $this->lastName,
                    'company' => $this->company ?: $client->company,
                    'phone' => $this->phone,
                    'address1' => $this->address1 ?: $client->address1,
                    'city' => $this->city ?: $client->city,
                    'state' => $this->state ?: $client->state,
                    'postcode' => $this->postcode ?: $client->postcode,
                    'country' => $this->country,
                ]);
            }

            if (! auth()->check()) {
                Auth::login($user);
            }

            $items = [[
                'product_id' => $product->id,
                'type' => 'hosting',
                'description' => $product->name.' — '.BillingCycle::label($this->cycle),
                'domain' => $domainName,
                'billing_cycle' => $this->cycle,
                'quantity' => 1,
                'unit_price' => $this->cyclePrice(),
            ]];

            if ($domainName) {
                $items[] = [
                    'type' => 'domain',
                    'description' => 'Domain registration — '.$domainName.' (1 year)',
                    'domain' => $domainName,
                    'billing_cycle' => 'annually',
                    'quantity' => 1,
                    'unit_price' => $this->domainPrice(),
                ];
            }

            $order = $orders->place($client, $items, [
                'currency' => $client->currency,
                'notes' => 'Checked out from the WEDO store.',
            ]);

            return [$order, $order->invoices()->first(), $client];
        });

        $invoice->load('client');

        if ($this->gatewayId) {
            $gateway = PaymentGateway::query()->where('active', true)->findOrFail($this->gatewayId);
            $payment = $payments->startGatewayPayment($invoice, $gateway);

            try {
                $checkout = $gateways->createCheckout($gateway, $invoice, $payment);

                if (! empty($checkout['redirect'])) {
                    return redirect()->away($checkout['redirect']);
                }
            } catch (\Throwable $e) {
                report($e);
                $this->addError('payment', 'We could not connect to the payment gateway. Please choose bank transfer or try again.');

                return null;
            }
        }

        SendTemplateEmailJob::dispatch('invoice_created', $invoice->client->email, [
            'client_name' => $invoice->client->fullName(),
            'invoice_number' => $invoice->number,
            'invoice_total' => wedo_money((float) $invoice->total, $invoice->currency),
            'due_date' => $invoice->due_date?->format('M j, Y'),
            'company_name' => Setting::get('company_name', 'WEDO Hosting'),
        ]);

        return redirect()->route('portal.invoices.show', $invoice->id)
            ->with('success', 'Order placed. Your invoice is ready — complete payment to activate your service.');
    }

    public function with(): array
    {
        return [
            'product' => $this->product(),
            'gateways' => PaymentGateway::query()->where('active', true)->where('driver', '!=', 'manual')->orderBy('sort_order')->get(),
            'cyclePrice' => $this->cyclePrice(),
            'domainPrice' => $this->domainPrice(),
            'total' => $this->total(),
            'taxRate' => (float) Setting::get('default_tax_rate', 0),
            'currency' => $this->currency(),
        ];
    }
}; ?>

<div> 
    <section class="border-b border-ink-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-wedo-600">Checkout</p>
            <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-ink-900">Complete your order</h1>
            <p class="mt-1 text-sm text-ink-500">{{ $product->name }} · {{ $product->typeLabel() }}</p>
        </div>
    </section>

    <form wire:submit="placeOrder">
        <div class="mx-auto grid max-w-7xl gap-8 px-4 py-10 sm:px-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                @error('payment')
                    <x-alert type="error">{{ $message }}</x-alert>
                @enderror

                <x-panel title="1. Choose your billing cycle">
                    <div class="grid gap-3 p-5 sm:grid-cols-3">
                        @foreach ($product->prices->where('active', true)->sortBy(fn ($p) => BillingCycle::months($p->cycle)) as $price)
                            <label class="cursor-pointer">
                                <input type="radio" wire:model.live="cycle" value="{{ $price->cycle }}" class="peer sr-only">
                                <div class="rounded-xl border border-ink-200 p-4 transition peer-checked:border-wedo-500 peer-checked:bg-wedo-50 peer-checked:ring-2 peer-checked:ring-wedo-500/20 hover:border-ink-300">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">{{ BillingCycle::label($price->cycle) }}</p>
                                    <p class="mt-1 text-lg font-bold text-ink-900">{{ wedo_money((float) $price->price, $currency) }}</p>
                                </div>
                            </label>
                        @endforeach
                        @if ($product->prices->isEmpty())
                            <label class="cursor-pointer sm:col-span-3">
                                <input type="radio" wire:model.live="cycle" value="{{ $product->billing_cycle }}" class="peer sr-only">
                                <div class="rounded-xl border border-ink-200 p-4 peer-checked:border-wedo-500 peer-checked:bg-wedo-50">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">{{ BillingCycle::label($product->billing_cycle) }}</p>
                                    <p class="mt-1 text-lg font-bold text-ink-900">{{ wedo_money((float) $product->price, $currency) }}</p>
                                </div>
                            </label>
                        @endif
                    </div>
                    @error('cycle') <p class="px-5 pb-4 text-xs text-red-600">{{ $message }}</p> @enderror
                </x-panel>

                <x-panel title="2. Your primary domain">
                    <div class="space-y-4 p-5">
                        <div class="flex items-start gap-3 rounded-xl border border-ink-200 p-4">
                            <input id="include-domain" type="checkbox" wire:model.live="includeDomain" class="mt-0.5 size-4 rounded border-ink-300 text-wedo-500 focus:ring-wedo-500">
                            <label for="include-domain" class="flex-1 cursor-pointer">
                                <span class="text-sm font-semibold text-ink-900">Register a new domain with this plan</span>
                                <span class="mt-0.5 block text-xs text-ink-500">Secure your name now. Domain registration is added to your invoice.</span>
                            </label>
                        </div>

                        @if ($includeDomain)
                            <div>
                                <label class="wedo-label">Domain name</label>
                                <input wire:model.live.debounce.400ms="domain" type="text" placeholder="yourbrand.com" class="wedo-input">
                                @error('domain') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                @if ($domainPrice > 0)
                                    <p class="mt-1.5 text-xs text-ink-500">Domain price: <span class="font-semibold text-ink-800">{{ wedo_money($domainPrice, $currency) }}</span> / year</p>
                                @endif
                            </div>
                        @endif
                    </div>
                </x-panel>

                <x-panel title="3. Account details">
                    <div class="grid gap-4 p-5 sm:grid-cols-2">
                        <div>
                            <label class="wedo-label">First name</label>
                            <input wire:model="firstName" type="text" class="wedo-input" autocomplete="given-name">
                            @error('firstName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="wedo-label">Last name</label>
                            <input wire:model="lastName" type="text" class="wedo-input" autocomplete="family-name">
                            @error('lastName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="wedo-label">Email address</label>
                            <input wire:model="email" type="email" class="wedo-input" autocomplete="email" @disabled(auth()->check())>
                            @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="wedo-label">Phone</label>
                            <input wire:model="phone" type="text" class="wedo-input" autocomplete="tel">
                            @error('phone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label class="wedo-label">Company (optional)</label>
                            <input wire:model="company" type="text" class="wedo-input">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="wedo-label">Address</label>
                            <input wire:model="address1" type="text" class="wedo-input" autocomplete="street-address">
                        </div>
                        <div>
                            <label class="wedo-label">City</label>
                            <input wire:model="city" type="text" class="wedo-input">
                        </div>
                        <div>
                            <label class="wedo-label">State / region</label>
                            <input wire:model="state" type="text" class="wedo-input">
                        </div>
                        <div>
                            <label class="wedo-label">Postal code</label>
                            <input wire:model="postcode" type="text" class="wedo-input">
                        </div>
                        <div>
                            <label class="wedo-label">Country</label>
                            <select wire:model="country" class="wedo-select">
                                @foreach (['ZA' => 'South Africa', 'NG' => 'Nigeria', 'GH' => 'Ghana', 'KE' => 'Kenya', 'GB' => 'United Kingdom', 'US' => 'United States', 'CA' => 'Canada'] as $code => $label)
                                    <option value="{{ $code }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('country') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>

                        @guest
                            <div class="sm:col-span-2">
                                <label class="wedo-label">Create a password</label>
                                <input wire:model="password" type="password" class="wedo-input" autocomplete="new-password">
                                @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                <p class="mt-1 text-xs text-ink-400">You'll use this to sign in to the client area.</p>
                            </div>
                        @endguest
                    </div>
                </x-panel>

                <x-panel title="4. Payment method">
                    <div class="space-y-3 p-5">
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 {{ ! $gatewayId ? 'border-wedo-500 bg-wedo-50/60' : 'border-ink-200' }}">
                            <input type="radio" wire:model="gatewayId" value="" class="mt-0.5 size-4 text-wedo-500">
                            <div>
                                <p class="text-sm font-semibold text-ink-900">Bank transfer</p>
                                <p class="text-xs text-ink-500">Pay by transfer and upload proof of payment. Your order activates after verification.</p>
                            </div>
                        </label>

                        @foreach ($gateways as $gateway)
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-ink-200 p-4 has-[:checked]:border-wedo-500 has-[:checked]:bg-wedo-50/60">
                                <input type="radio" wire:model="gatewayId" value="{{ $gateway->id }}" class="mt-0.5 size-4 text-wedo-500">
                                <div>
                                    <p class="text-sm font-semibold text-ink-900">{{ $gateway->label ?: $gateway->name }}</p>
                                    <p class="text-xs text-ink-500">{{ $gateway->instructions ?: 'Secure online payment.' }}</p>
                                </div>
                            </label>
                        @endforeach
                        @error('gatewayId') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </x-panel>
            </div>

            <div class="lg:sticky lg:top-24 lg:self-start">
                <div class="wedo-card overflow-hidden">
                    <div class="border-b border-ink-100 px-5 py-4">
                        <h2 class="text-sm font-semibold text-ink-900">Order summary</h2>
                    </div>
                    <div class="space-y-3 px-5 py-4 text-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="font-medium text-ink-900">{{ $product->name }}</p>
                                <p class="text-xs text-ink-500">{{ BillingCycle::label($cycle) }}</p>
                            </div>
                            <span class="font-semibold text-ink-900">{{ wedo_money($cyclePrice, $currency) }}</span>
                        </div>
                        @if ($includeDomain && $domainPrice > 0)
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="font-medium text-ink-900">{{ $domain ?: 'New domain' }}</p>
                                    <p class="text-xs text-ink-500">Domain registration · 1 year</p>
                                </div>
                                <span class="font-semibold text-ink-900">{{ wedo_money($domainPrice, $currency) }}</span>
                            </div>
                        @endif
                        @if ($taxRate > 0)
                            <div class="flex items-center justify-between text-ink-500">
                                <span>Tax ({{ $taxRate }}%)</span>
                                <span>{{ wedo_money($total - $cyclePrice - $domainPrice, $currency) }}</span>
                            </div>
                        @endif
                        <div class="flex items-center justify-between border-t border-ink-100 pt-3">
                            <span class="font-semibold text-ink-900">Total due</span>
                            <span class="text-xl font-extrabold text-ink-900">{{ wedo_money($total, $currency) }}</span>
                        </div>
                    </div>
                    <div class="border-t border-ink-100 p-5">
                        <label class="flex items-start gap-2.5 text-xs text-ink-600">
                            <input type="checkbox" wire:model="agree" class="mt-0.5 size-4 rounded border-ink-300 text-wedo-500">
                            <span>I agree to the terms of service, acceptable use policy and privacy policy.</span>
                        </label>
                        @error('agree') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror

                        <button type="submit" class="wedo-btn-primary mt-4 w-full justify-center" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="placeOrder">Place order · {{ wedo_money($total, $currency) }}</span>
                            <span wire:loading wire:target="placeOrder">Processing…</span>
                        </button>
                        <p class="mt-3 text-center text-[11px] text-ink-400">Secure checkout · 30-day money-back guarantee</p>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
