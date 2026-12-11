<?php

namespace App\Jobs;

use App\Models\Service;
use App\Services\AuditLogger;
use App\Services\Whm\WhmClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ServerActionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public int $serviceId, public string $action) {}

    public function handle(): void
    {
        $service = Service::with('server')->find($this->serviceId);

        if (! $service || ! $service->server) {
            return;
        }

        $client = new WhmClient($service->server);

        try {
            match ($this->action) {
                'suspend' => $client->suspendAccount($service->username, 'Suspended by WEDO billing'),
                'unsuspend' => $client->unsuspendAccount($service->username),
                'terminate' => $client->terminateAccount($service->username),
                default => null,
            };

            match ($this->action) {
                'suspend' => $service->update(['status' => Service::STATUS_SUSPENDED, 'suspended_at' => now()]),
                'unsuspend' => $service->update(['status' => Service::STATUS_ACTIVE, 'suspended_at' => null]),
                'terminate' => $service->update(['status' => Service::STATUS_TERMINATED, 'terminated_at' => now()]),
                default => null,
            };

            AuditLogger::record('service.'.$this->action, $service, 'Server action '.$this->action.' completed');
        } catch (\Throwable $e) {
            Log::error('Server action failed', ['service' => $service->id, 'action' => $this->action, 'error' => $e->getMessage()]);
            AuditLogger::record('service.'.$this->action.'_failed', $service, $e->getMessage());

            throw $e;
        }
    }
}
