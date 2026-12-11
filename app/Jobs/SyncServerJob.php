<?php

namespace App\Jobs;

use App\Models\Server;
use App\Services\Whm\WhmClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SyncServerJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $serverId) {}

    public function handle(): void
    {
        $server = Server::find($this->serverId);

        if (! $server) {
            return;
        }

        try {
            $client = new WhmClient($server);
            $client->testConnection();
        } catch (\Throwable $e) {
            $server->update(['status' => 'offline', 'last_checked_at' => now()]);
            Log::warning('Server sync failed', ['server' => $server->id, 'error' => $e->getMessage()]);
        }
    }
}
