<?php

namespace App\Jobs;

use App\PageSpeed\PageSpeed;
use App\PageSpeed\PageSpeedClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Job da fila "pagespeed": mede a velocidade de uma loja (celular ou computador).
 * Fica numa fila separada porque o Google demora até 1 minuto por análise
 * e isso não pode atrasar as verificações de "está no ar".
 */
class RunPageSpeed implements ShouldQueue
{
    use Queueable;

    public int $timeout = 200;

    public int $tries = 1;

    public function __construct(public int $storeId, public string $strategy)
    {
        $this->onQueue('pagespeed');
    }

    public function handle(PageSpeedClient $client): void
    {
        $url = DB::table('stores')->where('id', $this->storeId)->value('url');
        if ($url) {
            PageSpeed::save($this->storeId, $this->strategy, $client->analyze($url, $this->strategy));
        }
    }
}
