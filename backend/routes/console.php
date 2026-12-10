<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Agenda do worker (container "scheduler" roda `php artisan schedule:work`).
 * As verificações em si rodam na fila (container "worker" roda `php artisan queue:work`).
 */
Schedule::command('monitorly:dispatch-checks')->everyFiveSeconds()->withoutOverlapping();
Schedule::command('monitorly:send-alerts')->everyTenSeconds()->withoutOverlapping();
Schedule::command('monitorly:sync-clients')->cron('*/'.max(1, min(59, (int) config('monitorly.client_sync_minutes'))).' * * * *')->withoutOverlapping();
// Teste de outros lugares: decide as lojas esperando as sondas e avisa sonda sem sinal
Schedule::command('monitorly:probe-votes')->everyFiveSeconds()->withoutOverlapping();
Schedule::command('monitorly:server-watch')->everyMinute()->withoutOverlapping();
Schedule::command('monitorly:prune')->dailyAt('03:30');
Schedule::command('monitorly:pagespeed')->dailyAt(config('monitorly.pagespeed_time'))->withoutOverlapping();
// Aviso de SSL vencendo: 1x por dia, uma mensagem só com PDF (só envia em marco novo: 30, 15, 7 dias e vencido)
Schedule::command('monitorly:expiry-report')->dailyAt(config('monitorly.expiry_report_time'))->timezone('America/Sao_Paulo')->withoutOverlapping();
