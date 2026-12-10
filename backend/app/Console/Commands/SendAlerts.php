<?php

namespace App\Console\Commands;

use App\Alerts\AlertDispatcher;
use Illuminate\Console\Command;

class SendAlerts extends Command
{
    protected $signature = 'monitorly:send-alerts';

    protected $description = 'Envia os alertas pendentes por e-mail e Discord';

    public function handle(AlertDispatcher $d): int
    {
        $d->dispatchPending();

        return self::SUCCESS;
    }
}
