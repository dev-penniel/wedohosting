<?php

namespace App\Services\Registrar;

use App\Models\Registrar;
use App\Models\TldPrice;
use Illuminate\Support\Facades\Log;

class RegistrarManager
{
    public function driver(Registrar $registrar): RegistrarDriver
    {
        return match ($registrar->driver) {
            'namecheap' => new NamecheapRegistrar($registrar),
            'domainnameapi' => new DomainNameApiRegistrar($registrar),
            default => new SandboxRegistrar($registrar),
        };
    }

    public function default(): ?Registrar
    {
        return Registrar::query()->where('active', true)->orderBy('id')->first();
    }

    /**
     * Check a single domain through the active registrar, logging timing and status.
     */
    public function checkAvailability(string $domain): array
    {
        $started = microtime(true);
        $registrar = $this->default();

        if (! $registrar) {
            Log::warning('Domain availability check skipped: no active registrar', ['domain' => $domain]);

            throw new \RuntimeException('No active domain registrar is configured.');
        }

        try {
            $result = $this->driver($registrar)->checkAvailability($domain);
        } catch (\Throwable $e) {
            Log::warning('Domain availability check failed', [
                'domain' => $domain,
                'registrar_id' => $registrar->id,
                'driver' => $registrar->driver,
                'error' => $e->getMessage(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);

            throw $e;
        }

        Log::info('Domain availability checked', [
            'domain' => $domain,
            'registrar_id' => $registrar->id,
            'driver' => $registrar->driver,
            'status' => $result['status'] ?? (($result['available'] ?? null) === true ? 'AVAILABLE' : 'NOTAVAILABLE'),
            'available' => $result['available'] ?? null,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);

        return $result;
    }

    public function search(string $term): array
    {
        $started = microtime(true);
        $registrar = $this->default();
        $tlds = collect(TldPrice::query()->where('active', true)->orderBy('tld')->get())
            ->unique(fn ($tld) => strtolower(ltrim((string) $tld->tld, '.')))
            ->values();

        if ($tlds->isEmpty()) {
            $tlds = collect(['com', 'net', 'org', 'io', 'co'])->map(fn ($tld) => new TldPrice([
                'tld' => $tld, 'register_price' => 12, 'renew_price' => 14, 'transfer_price' => 12, 'margin_percent' => 20,
            ]));
        }

        $domains = $tlds->map(fn ($tld) => $term.'.'.strtolower(ltrim((string) $tld->tld, '.')))->values()->all();
        $checks = [];

        if ($registrar) {
            try {
                // Drivers run all TLD checks concurrently (or in a single batch call).
                // Missing/failed checks stay unknown rather than being marked available.
                $driver = $this->driver($registrar);
                $checks = collect($driver->checkAvailabilityMany($domains))
                    ->filter(fn ($row) => is_array($row) && ! empty($row['domain']))
                    ->keyBy(fn ($row) => strtolower((string) $row['domain']))
                    ->all();
            } catch (\Throwable $e) {
                Log::error('Domain availability search failed', [
                    'term' => $term,
                    'registrar_id' => $registrar->id,
                    'driver' => $registrar->driver,
                    'tld_count' => count($domains),
                    'error' => $e->getMessage(),
                    'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                ]);
            }
        } else {
            Log::warning('Domain availability search without an active registrar', [
                'term' => $term,
                'tld_count' => count($domains),
            ]);
        }

        $results = [];
        $counts = ['available' => 0, 'taken' => 0, 'errors' => 0];

        foreach ($tlds as $tld) {
            $domain = $term.'.'.strtolower(ltrim((string) $tld->tld, '.'));
            $check = $registrar ? ($checks[strtolower($domain)] ?? null) : null;
            $available = is_array($check) ? ($check['available'] ?? null) : null;
            $message = is_array($check)
                ? (string) ($check['message'] ?? ($available === true ? 'Available' : ($available === false ? 'Already registered' : 'Availability check unavailable.')))
                : ($registrar ? 'Availability check unavailable.' : 'No active domain registrar is configured.');

            if ($available === true) {
                $counts['available']++;
            } elseif ($available === false) {
                $counts['taken']++;
            } else {
                $counts['errors']++;

                if ($registrar && is_array($check) === false) {
                    Log::warning('Domain availability missing from registrar response', [
                        'domain' => $domain,
                        'registrar_id' => $registrar->id,
                        'driver' => $registrar->driver,
                    ]);
                }
            }

            $results[] = [
                'domain' => $domain,
                'tld' => $tld->tld,
                'available' => $available,
                'error' => $available === null,
                'status' => is_array($check) ? ($check['status'] ?? null) : null,
                'message' => $message,
                'register_price' => $tld->retailPrice('register'),
                'renew_price' => $tld->retailPrice('renew'),
                'transfer_price' => $tld->retailPrice('transfer'),
            ];
        }

        Log::info('Domain availability search completed', [
            'term' => $term,
            'registrar_id' => $registrar?->id,
            'driver' => $registrar?->driver,
            'tld_count' => count($domains),
            'available' => $counts['available'],
            'unavailable' => $counts['taken'],
            'errors' => $counts['errors'],
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);

        return $results;
    }
}
