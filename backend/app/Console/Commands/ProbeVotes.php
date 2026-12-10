<?php

namespace App\Console\Commands;

use App\Probes\Consensus;
use Illuminate\Console\Command;

class ProbeVotes extends Command
{
    protected $signature = 'monitorly:probe-votes';

    protected $description = 'Teste de outros lugares: decide as lojas que esperavam as sondas e avisa sonda sem sinal';

    public function handle(): int
    {
        $n = Consensus::resolvePending();
        if ($n) {
            $this->line("$n loja(s) decidida(s) pela votação");
        }
        Consensus::checkSilent();

        return self::SUCCESS;
    }
}
