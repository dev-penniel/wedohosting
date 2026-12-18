<?php

namespace App\Services\Registrar;

use App\Models\Registrar;
use App\Models\TldPrice;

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
        return Registrar::query()->where('active', true)->first();
    }

    public function search(string $term): array
    {
        $registrar = $this->default();
        $tlds = TldPrice::query()->where('active', true)->orderBy('tld')->get();

        if ($tlds->isEmpty()) {
            $tlds = collect(['com', 'net', 'org', 'io', 'co'])->map(fn ($tld) => new TldPrice([
                'tld' => $tld, 'register_price' => 12, 'renew_price' => 14, 'transfer_price' => 12, 'margin_percent' => 20,
            ]));
        }

        $results = [];
        foreach ($tlds as $tld) {
            $domain = $term.'.'.ltrim($tld->tld, '.');
            $available = true;
            $message = 'Available';

            if ($registrar) {
                try {
                    $check = $this->driver($registrar)->checkAvailability($domain);
                    $available = $check['available'] ?? true;
                    $message = $check['message'] ?? ($available ? 'Available' : 'Taken');
                } catch (\Throwable $e) {
                    $available = true;
                    $message = 'Availability check unavailable';
                }
            }

            $results[] = [
                'domain' => $domain,
                'tld' => $tld->tld,
                'available' => $available,
                'message' => $message,
                'register_price' => $tld->retailPrice('register'),
                'renew_price' => $tld->retailPrice('renew'),
                'transfer_price' => $tld->retailPrice('transfer'),
            ];
        }

        return $results;
    }
}
