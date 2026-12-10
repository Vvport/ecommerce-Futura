<?php

namespace App\Console\Commands;

use App\Jobs\RunPageSpeed;
use App\PageSpeed\PageSpeedClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RunPageSpeedAll extends Command
{
    protected $signature = 'monitorly:pagespeed {--store=* : só estas lojas (ID)}';

    protected $description = 'Coloca na fila a análise de velocidade (Google PageSpeed) das lojas ativas, no celular e no computador';

    public function handle(): int
    {
        if (! PageSpeedClient::configured()) {
            $this->warn('PAGESPEED_API_KEY não configurada no .env: análise de velocidade desligada.');

            return self::SUCCESS;
        }
        $ids = array_map('intval', (array) $this->option('store'));
        $stores = DB::table('stores')->where('active', true)->when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('id')->pluck('id');
        foreach ($stores as $id) {
            RunPageSpeed::dispatch($id, 'mobile');
            RunPageSpeed::dispatch($id, 'desktop');
        }
        $this->line(count($stores).' loja(s) na fila de velocidade');

        return self::SUCCESS;
    }
}
