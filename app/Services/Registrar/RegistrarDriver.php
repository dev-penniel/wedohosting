<?php

namespace App\Services\Registrar;

interface RegistrarDriver
{
    public function checkAvailability(string $domain): array;

    /**
     * Check several domains, executing independent requests concurrently where possible.
     *
     * @param  array<int, string>  $domains
     * @return array<int, array<string, mixed>>
     */
    public function checkAvailabilityMany(array $domains): array;

    public function register(string $domain, int $years, array $contact = []): array;

    public function renew(string $domain, int $years): array;

    public function transfer(string $domain, string $authCode): array;

    public function getInfo(string $domain): array;

    public function getDns(string $domain): array;

    public function setDns(string $domain, array $records): array;

    public function testConnection(): bool;
}
