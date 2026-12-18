<?php

namespace App\Jobs;

use App\Models\Domain;
use App\Services\AuditLogger;
use App\Services\Registrar\RegistrarManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class RegisterDomainJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 120;

    public function __construct(public int $domainId) {}

    public function handle(RegistrarManager $registrars): void
    {
        $domain = Domain::with(['registrar', 'client'])->find($this->domainId);

        if (! $domain || ! $domain->registrar) {
            return;
        }

        try {
            $result = $registrars->driver($domain->registrar)->register($domain->domain, 1, [
                'first_name' => $domain->client->first_name,
                'last_name' => $domain->client->last_name,
                'email' => $domain->client->email,
                'address1' => $domain->client->address1,
                'city' => $domain->client->city,
                'state' => $domain->client->state,
                'postcode' => $domain->client->postcode,
                'country' => $domain->client->country,
                'phone' => $domain->client->phone,
            ]);

            $expiresAt = isset($result['expires_at'])
                ? Carbon::parse($result['expires_at'])
                : now()->addYear();

            $remoteStatus = strtolower((string) ($result['status'] ?? 'active'));
            $isActive = in_array($remoteStatus, ['active', 'ok', ''], true);

            $domain->update([
                'status' => $isActive ? 'active' : 'pending',
                'registration_date' => now()->toDateString(),
                'expiry_date' => $expiresAt->toDateString(),
                'transfer_secret' => $domain->transfer_secret,
            ]);

            AuditLogger::record('domain.registered', $domain, 'Domain registered via '.$domain->registrar->name, ['result' => $result]);
        } catch (\Throwable $e) {
            Log::error('Domain registration failed', ['domain' => $domain->id, 'error' => $e->getMessage()]);
            $domain->update(['notes' => trim(($domain->notes ? $domain->notes."\n" : '').'Registration error: '.$e->getMessage())]);

            throw $e;
        }
    }
}
