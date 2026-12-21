<?php

namespace App\Services\Registrar;

use App\Models\Registrar;

class SandboxRegistrar implements RegistrarDriver
{
    public function __construct(protected Registrar $registrar) {}

    public function checkAvailability(string $domain): array
    {
        // Deterministic sandbox: some names are unavailable so the flow can be tested end-to-end.
        $taken = str_contains($domain, 'taken') || str_ends_with($domain, '.invalid')
            || (crc32($domain) % 7 === 0);

        return [
            'domain' => $domain,
            'available' => ! $taken,
            'premium' => false,
            'price' => null,
            'status' => $taken ? 'NOTAVAILABLE' : 'AVAILABLE',
            'error' => false,
            'message' => $taken ? 'Domain is already registered.' : 'Domain is available.',
        ];
    }

    public function checkAvailabilityMany(array $domains): array
    {
        return array_map(fn (string $domain) => $this->checkAvailability($domain), array_values($domains));
    }

    public function register(string $domain, int $years, array $contact = []): array
    {
        return ['success' => true, 'domain' => $domain, 'years' => $years, 'expires_at' => now()->addYears($years), 'message' => 'Registered via sandbox registrar.'];
    }

    public function renew(string $domain, int $years): array
    {
        return ['success' => true, 'domain' => $domain, 'expires_at' => now()->addYears($years)];
    }

    public function transfer(string $domain, string $authCode): array
    {
        return ['success' => true, 'domain' => $domain, 'status' => 'pending_transfer'];
    }

    public function getInfo(string $domain): array
    {
        return ['success' => true, 'domain' => $domain, 'status' => 'active'];
    }

    public function getDns(string $domain): array
    {
        return [
            ['type' => 'A', 'name' => '@', 'value' => '76.76.21.21', 'ttl' => 3600],
            ['type' => 'CNAME', 'name' => 'www', 'value' => $domain, 'ttl' => 3600],
            ['type' => 'MX', 'name' => '@', 'value' => 'mail.'.$domain, 'ttl' => 3600, 'priority' => 10],
        ];
    }

    public function setDns(string $domain, array $records): array
    {
        return ['success' => true, 'domain' => $domain, 'records' => $records];
    }

    public function testConnection(): bool
    {
        return true;
    }
}
