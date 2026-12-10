<?php

namespace App\Console\Commands;

use App\Jobs\CheckStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pega as lojas cuja verificação venceu e coloca na fila.
 * FOR UPDATE SKIP LOCKED garante que a mesma loja não entra duas vezes,
 * mesmo com vários workers.
 */
class DispatchChecks extends Command
{
    protected $signature = 'monitorly:dispatch-checks';

    protected $description = 'Coloca na fila as lojas que precisam ser verificadas agora';

    public function handle(): int
    {
        $due = DB::select(<<<'SQL'
            UPDATE stores s SET next_check_at = now() + make_interval(mins => s.interval_minutes)
            WHERE s.id IN (SELECT id FROM stores WHERE active AND next_check_at <= now() AND confirm_requested_at IS NULL ORDER BY next_check_at LIMIT 200 FOR UPDATE SKIP LOCKED)
            RETURNING s.id
        SQL);
        foreach ($due as $s) {
            CheckStore::dispatch($s->id);
        }
        if ($due) {
            $this->line(count($due).' loja(s) na fila');
        }

        return self::SUCCESS;
    }
}
