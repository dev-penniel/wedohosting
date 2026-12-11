<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\Service;
use App\Services\AuditLogger;
use App\Services\Whm\WhmClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ProvisionServiceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public int $serviceId) {}

    public function handle(): void
    {
        $service = Service::with(['server', 'product', 'order'])->find($this->serviceId);

        if (! $service || ! $service->server) {
            return;
        }

        $client = new WhmClient($service->server);

        try {
            $client->createAccount([
                'username' => $service->username,
                'domain' => $service->domain,
                'password' => $service->password,
                'pkgname' => $service->product?->whm_package ?: 'default',
                'contactemail' => $service->client->email,
                'cpmod' => 'jupiter',
            ]);

            $service->update([
                'status' => Service::STATUS_ACTIVE,
                'whm_account' => $service->username,
            ]);

            AuditLogger::record('service.provisioned', $service, 'Hosting account provisioned on '.$service->server->name);

            if ($service->order) {
                app(\App\Services\Billing\OrderService::class)->completeIfProvisioned($service->order);
            }
        } catch (\Throwable $e) {
            Log::error('Service provisioning failed', ['service' => $service->id, 'error' => $e->getMessage()]);
            $service->update(['notes' => trim(($service->notes ? $service->notes."\n" : '').'Provisioning error: '.$e->getMessage())]);
            AuditLogger::record('service.provision_failed', $service, 'Provisioning failed: '.$e->getMessage());

            throw $e;
        }
    }
}
