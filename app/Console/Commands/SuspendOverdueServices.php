<?php

namespace App\Console\Commands;

use App\Jobs\ServerActionJob;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\Setting;
use App\Services\Mail\EmailService;
use Illuminate\Console\Command;

class SuspendOverdueServices extends Command
{
    protected $signature = 'services:suspend-overdue';

    protected $description = 'Suspend services whose accounts remain overdue beyond the grace period';

    public function handle(EmailService $email): int
    {
        $grace = (int) Setting::get('suspension_grace_days', 3);
        $services = Service::query()
            ->with('client')
            ->where('status', Service::STATUS_ACTIVE)
            ->whereNotNull('next_due_date')
            ->whereDate('next_due_date', '<', now()->subDays($grace)->toDateString())
            ->get();

        $suspended = 0;
        foreach ($services as $service) {
            $hasOverdue = $service->client->invoices()
                ->where('status', Invoice::STATUS_OVERDUE)
                ->exists();

            if (! $hasOverdue) {
                continue;
            }

            if ($service->server) {
                ServerActionJob::dispatch($service->id, 'suspend');
            } else {
                $service->update(['status' => Service::STATUS_SUSPENDED, 'suspended_at' => now()]);
            }

            $email->sendTemplate('service_suspended', $service->client->email, [
                'client_name' => $service->client->fullName(),
                'service_domain' => $service->domain,
                'company_name' => Setting::get('company_name', 'WEDO Hosting'),
            ]);

            AuditLog::create([
                'action' => 'service.auto_suspended',
                'model_type' => $service->getMorphClass(),
                'model_id' => $service->id,
                'description' => 'Suspended for non-payment',
            ]);

            $suspended++;
        }

        $this->info("Suspended {$suspended} service(s).");

        return self::SUCCESS;
    }
}
