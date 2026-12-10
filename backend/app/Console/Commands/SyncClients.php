<?php

namespace App\Console\Commands;

use App\Clients\ClientSync;
use Illuminate\Console\Command;

class SyncClients extends Command
{
    protected $signature = 'monitorly:sync-clients';

    protected $description = 'Sincroniza clientes e lojas com o sistema interno';

    public function handle(): int
    {
        $r = ClientSync::run();
        $this->info("{$r['clients']} clientes e {$r['stores']} lojas ({$r['source']})");
        foreach ($r['skipped'] as $s) {
            $this->warn("Ignorada: $s");
        }

        return self::SUCCESS;
    }
}
