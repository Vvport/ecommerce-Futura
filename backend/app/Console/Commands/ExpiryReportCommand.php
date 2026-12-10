<?php

namespace App\Console\Commands;

use App\Alerts\ExpiryReport;
use Illuminate\Console\Command;

class ExpiryReportCommand extends Command
{
    protected $signature = 'monitorly:expiry-report
        {--force : envia mesmo sem marco novo}
        {--dry-run : só mostra o que seria enviado}
        {--pdf= : salva o PDF neste caminho (não envia nada)}';

    protected $description = 'Aviso diário de SSL e domínio vencendo: uma mensagem só (e-mail + Discord) com PDF de todos os clientes';

    public function handle(ExpiryReport $report): int
    {
        if ($path = $this->option('pdf')) {
            file_put_contents($path, $report->pdf($report->collect()));
            $this->info("PDF salvo em $path");

            return self::SUCCESS;
        }
        $r = $report->run((bool) $this->option('force'), (bool) $this->option('dry-run'));
        $this->line("SSL: {$r['ssl']} · Domínio: {$r['domain']} · Marcos novos: {$r['new']}");
        if ($r['sent']) {
            $this->info('Aviso enviado (uma mensagem com PDF).');
        } elseif (! $this->option('dry-run')) {
            $this->line($r['new'] ? 'Não enviado.' : 'Nada novo para avisar hoje.');
        }
        if ($r['error']) {
            $this->error($r['error']);
        }

        return self::SUCCESS;
    }
}
