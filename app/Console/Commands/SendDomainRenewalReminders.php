<?php

namespace App\Console\Commands;

use App\Models\Domain;
use App\Models\Setting;
use App\Services\Mail\EmailService;
use Illuminate\Console\Command;

class SendDomainRenewalReminders extends Command
{
    protected $signature = 'domains:renewal-reminders';

    protected $description = 'Send renewal reminders for domains expiring soon';

    public function handle(EmailService $email): int
    {
        $window = (int) Setting::get('domain_renewal_reminder_days', 30);

        $domains = Domain::query()
            ->with('client')
            ->where('status', 'active')
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', now()->addDays($window)->toDateString())
            ->whereDate('expiry_date', '>=', now()->toDateString())
            ->get();

        foreach ($domains as $domain) {
            $email->sendTemplate('domain_expiry', $domain->client->email, [
                'client_name' => $domain->client->fullName(),
                'domain_name' => $domain->domain,
                'expiry_date' => $domain->expiry_date?->format('M j, Y'),
                'company_name' => Setting::get('company_name', 'WEDO Hosting'),
            ]);
        }

        $this->info("Sent {$domains->count()} domain reminder(s).");

        return self::SUCCESS;
    }
}
