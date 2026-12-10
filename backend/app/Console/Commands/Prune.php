<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Prune extends Command
{
    protected $signature = 'monitorly:prune';

    protected $description = 'Apaga histórico antigo (CHECK_RETENTION_DAYS)';

    public function handle(): int
    {
        $days = config('monitorly.check_retention_days');
        DB::delete('DELETE FROM checks WHERE checked_at < now() - make_interval(days => ?)', [$days]);
        DB::delete('DELETE FROM events WHERE created_at < now() - make_interval(days => ?)', [$days]);
        DB::delete('DELETE FROM pagespeed_results WHERE checked_at < now() - make_interval(days => ?)', [config('monitorly.pagespeed_retention_days')]);
        DB::delete('DELETE FROM server_reports WHERE received_at < now() - make_interval(days => ?)', [$days]);
        DB::delete("DELETE FROM alerts WHERE created_at < now() - interval '30 days'");

        return self::SUCCESS;
    }
}
