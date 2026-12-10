<?php

namespace App\Jobs;

use App\Monitor\Runner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Job da fila: verifica uma loja (e o SSL/domínio quando estiverem desatualizados). */
class CheckStore implements ShouldQueue
{
    use Queueable;

    public int $timeout = 180;
    public int $tries = 1;

    public function __construct(public int $storeId)
    {
    }

    public function handle(Runner $runner): void
    {
        $store = DB::selectOne('SELECT s.*, c.name AS client_name FROM stores s JOIN clients c ON c.id = s.client_id WHERE s.id = ?', [$this->storeId]);
        if (! $store || ! $store->active) {
            return;
        }
        $r = $runner->runCheck($store);
        Log::debug('verificação', ['store' => $store->name, 'status' => $r['classification']['status'], 'ms' => $r['result']->responseMs]);
        if (! $store->ssl_checked_at || strtotime($store->ssl_checked_at) < time() - 3600) {
            $runner->runSslAndDomain($store);
        }
    }
}
