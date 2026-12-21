<?php

namespace App\Services\Billing;

use App\Jobs\ProvisionServiceJob;
use App\Jobs\RegisterDomainJob;
use App\Jobs\SendTemplateEmailJob;
use App\Models\BillingCycle;
use App\Models\Client;
use App\Models\Domain;
use App\Models\Order;
use App\Models\OrderForm;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Registrar;
use App\Models\Service;
use App\Models\Setting;
use App\Models\TldPrice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderService
{
    public function __construct(protected InvoiceService $invoices) {}

    public function nextNumber(): string
    {
        $sequence = Order::query()->count() + 1001;

        do {
            $number = 'ORD-'.now()->year.'-'.$sequence;
            $sequence++;
        } while (Order::query()->where('number', $number)->exists());

        return $number;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function place(Client $client, array $items, array $options = []): Order
    {
        return DB::transaction(function () use ($client, $items, $options) {
            $subtotal = collect($items)->sum(fn ($item) => ($item['unit_price'] ?? 0) * ($item['quantity'] ?? 1));
            $taxRate = (float) Setting::get('default_tax_rate', 0);
            $tax = round($subtotal * ($taxRate / 100), 2);

            $form = OrderForm::query()->where('active', true)->first();

            $order = Order::create([
                'client_id' => $client->id,
                'order_form_id' => $options['order_form_id'] ?? $form?->id,
                'number' => $this->nextNumber(),
                'status' => Order::STATUS_PENDING,
                'payment_status' => 'unpaid',
                'subtotal' => $subtotal,
                'tax' => $tax,
                'total' => round($subtotal + $tax, 2),
                'currency' => strtoupper((string) ($options['currency'] ?? $client->currency ?? wedo_default_currency())),
                'notes' => $options['notes'] ?? null,
                'ip_address' => request()->ip(),
                'placed_at' => now(),
            ]);

            foreach ($items as $item) {
                $quantity = $item['quantity'] ?? 1;
                $order->items()->create([
                    'product_id' => $item['product_id'] ?? null,
                    'type' => $item['type'] ?? 'hosting',
                    'description' => $item['description'],
                    'domain' => $item['domain'] ?? null,
                    'billing_cycle' => $item['billing_cycle'] ?? null,
                    'quantity' => $quantity,
                    'unit_price' => $item['unit_price'] ?? 0,
                    'total' => round($quantity * ($item['unit_price'] ?? 0), 2),
                    'config' => $item['config'] ?? null,
                ]);
            }

            $invoice = $this->invoices->createForClient($client, collect($items)->map(fn ($item) => [
                'description' => $item['description'],
                'quantity' => $item['quantity'] ?? 1,
                'unit_price' => $item['unit_price'] ?? 0,
                'type' => $item['type'] ?? 'service',
            ])->all(), [
                'currency' => $order->currency,
                'notes' => 'Order '.$order->number,
            ]);

            $invoice->update(['order_id' => $order->id, 'status' => \App\Models\Invoice::STATUS_UNPAID]);

            $order->update(['payment_status' => 'unpaid']);

            return $order->fresh(['items', 'invoices']);
        });
    }

    public function finalize(Order $order): void
    {
        if (in_array($order->status, [Order::STATUS_ACTIVE, Order::STATUS_PROCESSING], true)) {
            $this->completeIfProvisioned($order);

            return;
        }

        DB::transaction(function () use ($order) {
            $order->update(['status' => Order::STATUS_PROCESSING]);

            foreach ($order->items as $item) {
                if ($item->type === 'domain') {
                    $this->createDomain($order, $item);
                } else {
                    $this->createService($order, $item);
                }
            }
        });

        SendTemplateEmailJob::dispatch('order_confirmation', $order->client->email, [
            'client_name' => $order->client->fullName(),
            'order_number' => $order->number,
            'order_total' => wedo_money((float) $order->total, $order->currency),
        ]);

        $this->completeIfProvisioned($order);
    }

    protected function createService(Order $order, OrderItem $item): Service
    {
        $product = $item->product_id ? Product::find($item->product_id) : null;
        $server = $product?->server;
        $domain = $item->domain ?: 'service-'.$order->id.'-'.$item->id.'.wedo.test';
        $username = $this->usernameFor($domain, $order->client);

        $service = Service::create([
            'client_id' => $order->client_id,
            'product_id' => $product?->id,
            'server_id' => $server?->id,
            'order_id' => $order->id,
            'domain' => $domain,
            'username' => $username,
            'password' => Str::password(16, symbols: false),
            'status' => Service::STATUS_PENDING,
            'billing_cycle' => $item->billing_cycle ?: ($product?->billing_cycle ?? 'monthly'),
            'amount' => $item->unit_price,
            'setup_fee' => $product?->setup_fee ?? 0,
            'registration_date' => now()->toDateString(),
            'next_due_date' => BillingCycle::advance(now(), $item->billing_cycle ?: ($product?->billing_cycle ?? 'monthly'))->toDateString(),
            'whm_account' => $username,
        ]);

        if ($server && $server->active) {
            ProvisionServiceJob::dispatch($service->id);
        } else {
            $service->update(['status' => Service::STATUS_ACTIVE]);
        }

        return $service;
    }

    protected function createDomain(Order $order, OrderItem $item): Domain
    {
        $domainName = strtolower(trim($item->domain ?? ''));
        if (! $domainName) {
            return new Domain;
        }

        $parts = explode('.', $domainName);
        $tld = count($parts) > 1 ? implode('.', array_slice($parts, 1)) : 'com';
        $registrar = Registrar::query()->where('active', true)->first();

        $domain = Domain::firstOrCreate(
            ['domain' => $domainName],
            [
                'client_id' => $order->client_id,
                'registrar_id' => $registrar?->id,
                'tld' => $tld,
                'status' => 'pending',
                'registration_date' => now()->toDateString(),
                'expiry_date' => now()->addYear()->toDateString(),
                'auto_renew' => true,
                'privacy' => true,
                'amount' => $item->unit_price,
            ],
        );

        if ($registrar && $domain->wasRecentlyCreated) {
            RegisterDomainJob::dispatch($domain->id);
        } elseif ($domain->wasRecentlyCreated) {
            $domain->update(['status' => 'active']);
        }

        return $domain;
    }

    protected function usernameFor(string $domain, Client $client): string
    {
        $base = preg_replace('/[^a-z0-9]/', '', strtolower(explode('.', $domain)[0]));
        $base = substr($base ?: 'client'.$client->id, 0, 8);
        $username = $base;
        $suffix = 1;

        while (Service::query()->where('username', $username)->exists()) {
            $username = substr($base, 0, 6).$suffix;
            $suffix++;
        }

        return $username;
    }

    public function completeIfProvisioned(Order $order): void
    {
        $order->refresh();
        $services = $order->services()->get();

        if ($services->isEmpty()) {
            $order->update(['status' => Order::STATUS_ACTIVE, 'payment_status' => 'paid', 'completed_at' => now()]);

            return;
        }

        if ($services->every(fn (Service $service) => in_array($service->status, [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED], true))) {
            $order->update(['status' => Order::STATUS_ACTIVE, 'payment_status' => 'paid', 'completed_at' => now()]);
        }
    }

    public function domainPriceFor(string $tld, string $type = 'register'): float
    {
        $price = TldPrice::query()->where('tld', ltrim($tld, '.'))->where('active', true)->first();

        return $price?->retailPrice($type) ?? 0.0;
    }
}
