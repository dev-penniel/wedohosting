<?php

namespace App\Jobs;

use App\Models\Domain;
use App\Services\AuditLogger;
use App\Services\Registrar\RegistrarManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class RegisterDomainJob implements ShouldQueue
{
    use Queueable;

    /**
     * Domain registrations debit the reseller balance, so never blind-retry after
     * an ambiguous failure. Failures stay on the domain notes for manual review.
     */
    public int $tries = 1;

    public function __construct(public int $domainId) {}

    public function handle(RegistrarManager $registrars): void
    {
        $domain = Domain::with(['registrar', 'client'])->find($this->domainId);

        if (! $domain) {
            return;
        }

        if ($domain->status === 'active') {
            Log::info('Domain registration skipped: domain already active', [
                'domain_id' => $domain->id,
                'domain' => $domain->domain,
            ]);

            return;
        }

        if (! $domain->registrar) {
            Log::warning('Domain registration skipped: no registrar assigned', ['domain_id' => $domain->id, 'domain' => $domain->domain]);

            return;
        }

        if (! $domain->client) {
            Log::warning('Domain registration skipped: no client assigned', ['domain_id' => $domain->id, 'domain' => $domain->domain]);

            return;
        }

        $lock = Cache::lock('domain-register:'.$domain->id, 300);

        if (! $lock->get()) {
            Log::warning('Domain registration skipped: already in progress', [
                'domain_id' => $domain->id,
                'domain' => $domain->domain,
            ]);

            return;
        }

        $started = microtime(true);
        $context = [
            'domain_id' => $domain->id,
            'domain' => $domain->domain,
            'registrar_id' => $domain->registrar->id,
            'driver' => $domain->registrar->driver,
        ];

        Log::info('Domain registration started', $context + ['years' => 1]);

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

            Log::info('Domain registration completed', $context + [
                'status' => $domain->status,
                'remote_status' => $remoteStatus,
                'expiry_date' => $expiresAt->toDateString(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);

            AuditLogger::record('domain.registered', $domain, 'Domain registered via '.$domain->registrar->name, [
                'success' => $result['success'] ?? true,
                'status' => $result['status'] ?? null,
                'expires_at' => $result['expires_at'] ?? null,
            ]);
        } catch (\Throwable $e) {
            $outcomeUnknown = $e->getPrevious() instanceof ConnectionException;

            Log::error('Domain registration failed', $context + [
                'error' => $e->getMessage(),
                'exception' => $e::class,
                'outcome_unknown' => $outcomeUnknown,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);

            $note = $outcomeUnknown
                ? 'Registration outcome unknown (timeout/connection error; check the registrar before retrying): '.$e->getMessage()
                : 'Registration error: '.$e->getMessage();

            $domain->update(['notes' => trim(($domain->notes ? $domain->notes."\n" : '').$note)]);

            throw $e;
        } finally {
            $lock->release();
        }
    }
}
