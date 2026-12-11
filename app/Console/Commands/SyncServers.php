<?php

namespace App\Console\Commands;

use App\Jobs\SyncServerJob;
use App\Models\Server;
use Illuminate\Console\Command;

class SyncServers extends Command
{
    protected $signature = 'servers:sync';

    protected $description = 'Check connectivity and status of all WHM servers';

    public function handle(): int
    {
        $servers = Server::query()->where('active', true)->get();

        foreach ($servers as $server) {
            SyncServerJob::dispatch($server->id);
        }

        $this->info("Queued checks for {$servers->count()} server(s).");

        return self::SUCCESS;
    }
}
