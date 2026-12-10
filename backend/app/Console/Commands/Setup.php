<?php

namespace App\Console\Commands;

use App\Clients\ClientSync;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Preparação ao subir: migrações, primeiro administrador, primeira sincronização
 * e (opcional) histórico de demonstração. Pode rodar em vários containers ao mesmo tempo:
 * uma trava no Postgres garante que só um faz o trabalho.
 */
class Setup extends Command
{
    protected $signature = 'monitorly:setup';

    protected $description = 'Prepara o banco e os dados iniciais do Monitorly';

    public function handle(): int
    {
        DB::statement('SELECT pg_advisory_lock(424242)');
        try {
            $this->call('migrate', ['--force' => true]);
            $this->ensureAdmin();
            if (! DB::table('clients')->exists()) {
                try {
                    $r = ClientSync::run();
                    $this->info("Clientes sincronizados: {$r['clients']} ({$r['source']})");
                } catch (\Throwable $e) {
                    $this->error('Falha na primeira sincronização: '.$e->getMessage());
                }
            }
            if (config('monitorly.demo_history')) {
                $this->demoHistory();
            }
        } finally {
            DB::statement('SELECT pg_advisory_unlock(424242)');
        }

        return self::SUCCESS;
    }

    private function ensureAdmin(): void
    {
        if (DB::table('users')->exists()) {
            return;
        }
        $a = config('monitorly.admin');
        $id = DB::table('users')->insertGetId([
            'name' => $a['name'], 'email' => strtolower($a['email']), 'password' => Hash::make($a['password']),
            'role' => 'admin', 'must_change_password' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (array_keys(Settings::ALERT_TYPES) as $t) {
            DB::table('alert_subscriptions')->insert(['user_id' => $id, 'type' => $t]);
        }
        $this->warn("Administrador criado: {$a['email']} (troque a senha no primeiro acesso)");
    }

    /** Gera 30 dias de histórico fictício para a demonstração (só se ainda não houver histórico). */
    private function demoHistory(): void
    {
        if (DB::table('checks')->exists()) {
            return;
        }
        $stores = DB::select('SELECT s.*, c.name AS client_name FROM stores s JOIN clients c ON c.id = s.client_id');
        $step = 30; // minutos
        $points = 30 * 24 * 60 / $step;
        mt_srand(42);
        $rand = fn () => mt_rand() / mt_getrandmax();

        foreach ($stores as $s) {
            $u = $s->url;
            $profile = str_contains($u, 'delay') ? 'slow' : (str_contains($u, 'status/5') ? 'bad' : (str_contains($u, 'badssl') || str_contains($u, 'ficticia') ? 'broken' : 'good'));
            $base = $profile === 'slow' ? 2600 : ($profile === 'good' ? 350 : 700);
            $rows = [];
            $outage = 0;
            $outageStatus = 'offline';
            for ($i = $points; $i > 0; $i--) {
                $t = now()->subMinutes($i * $step);
                $status = 'online';
                $ms = (int) round($base * (0.6 + $rand() * 0.8));
                $code = 200;
                $err = null;
                $etype = null;
                if ($outage > 0) {
                    $outage--;
                    $status = $outageStatus;
                } else {
                    $r = $rand();
                    $pOff = $profile === 'bad' ? 0.03 : ($profile === 'broken' ? 0.015 : 0.0015);
                    $pSlow = $profile === 'slow' ? 0.25 : 0.006;
                    if ($r < $pOff) {
                        $outage = (int) floor($rand() * 5);
                        $status = $outageStatus = 'offline';
                    } elseif ($r < $pOff + $pSlow) {
                        $status = $outageStatus = 'unstable';
                        $outage = (int) floor($rand() * 2);
                    }
                }
                if ($status === 'offline') {
                    $k = $rand();
                    if ($k < 0.5) {
                        [$code, $etype, $err] = [503, 'http_5xx', 'Servidor respondeu com erro 503 (confirmado após 3 tentativas)'];
                    } elseif ($k < 0.8) {
                        [$code, $ms, $etype, $err] = [null, 15000, 'timeout', 'Tempo limite excedido (timeout) (confirmado após 3 tentativas)'];
                    } else {
                        [$code, $ms, $etype, $err] = [null, 0, 'connection', 'Falha de conexão (Connection refused) (confirmado após 3 tentativas)'];
                    }
                } elseif ($status === 'unstable') {
                    $ms = (int) round($s->slow_threshold_ms * (1.1 + $rand()));
                    [$etype, $err] = ['slow', "Lentidão: $ms ms (limite {$s->slow_threshold_ms} ms)"];
                }
                $rows[] = ['store_id' => $s->id, 'checked_at' => $t, 'status' => $status, 'http_code' => $code, 'response_ms' => $ms ?: null, 'error_type' => $etype, 'error_message' => $err];
            }

            DB::transaction(function () use ($rows, $s) {
                foreach (array_chunk($rows, 500) as $chunk) {
                    DB::table('checks')->insert($chunk);
                }
                // incidentes já resolvidos para cada período de problema
                $start = null;
                $last = count($rows) - 1;
                foreach ($rows as $i => $r) {
                    $bad = $r['status'] !== 'online';
                    if ($bad && ! $start) {
                        $start = $r;
                    }
                    if ($start && (! $bad || $i === $last)) {
                        if ($i === $last && $bad) {
                            break; // o problema atual fica para o monitor de verdade
                        }
                        $dur = $r['checked_at']->getTimestamp() - $start['checked_at']->getTimestamp();
                        $sev = $start['status'] === 'offline' ? 'critical' : 'warning';
                        $label = $start['status'] === 'offline' ? 'Indisponibilidade' : 'Lentidão';
                        $id = DB::table('incidents')->insertGetId([
                            'store_id' => $s->id, 'client_id' => $s->client_id, 'type' => $start['error_type'], 'severity' => $sev, 'status' => 'resolvido',
                            'title' => "$label em {$s->name}", 'http_code' => $start['http_code'], 'response_ms' => $start['response_ms'],
                            'started_at' => $start['checked_at'], 'last_seen_at' => $r['checked_at'], 'recovered_at' => $r['checked_at'],
                            'resolved_at' => $r['checked_at'], 'duration_seconds' => $dur,
                        ]);
                        DB::table('incident_updates')->insert([
                            ['incident_id' => $id, 'kind' => 'system', 'message' => "Incidente aberto automaticamente: {$start['error_message']}", 'created_at' => $start['checked_at']],
                            ['incident_id' => $id, 'kind' => 'system', 'message' => 'Loja voltou a funcionar.', 'created_at' => $r['checked_at']],
                        ]);
                        DB::table('events')->insert([
                            ['store_id' => $s->id, 'client_id' => $s->client_id, 'type' => $start['error_type'], 'level' => $sev, 'message' => "{$s->name} ({$s->client_name}): {$start['error_message']}", 'created_at' => $start['checked_at']],
                            ['store_id' => $s->id, 'client_id' => $s->client_id, 'type' => 'recovered', 'level' => 'success', 'message' => "{$s->name} ({$s->client_name}) voltou a funcionar", 'created_at' => $r['checked_at']],
                        ]);
                        $start = null;
                    }
                }
            });
        }
        $this->info('Histórico de demonstração gerado (30 dias).');
    }
}
