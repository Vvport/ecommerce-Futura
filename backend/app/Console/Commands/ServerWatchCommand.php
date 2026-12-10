<?php

namespace App\Console\Commands;

use App\Servers\ServerWatch;
use Illuminate\Console\Command;

class ServerWatchCommand extends Command
{
    protected $signature = 'monitorly:server-watch';

    protected $description = 'Avisa quando o agente de um servidor para de mandar dados';

    public function handle(ServerWatch $w): int
    {
        $w->checkSilent();

        return self::SUCCESS;
    }
}
