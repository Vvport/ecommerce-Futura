<?php

namespace App\Servers;

use App\Alerts\AlertQueue;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Recebe o resumo do agente, guarda e procura sinais de ataque ou problema:
 * DDoS (acessos muito acima do normal), um IP acessando demais, força bruta no login,
 * varredura de falhas, muitos erros 5xx, SYN flood, CPU/memória/disco no limite.
 *
 * Cada problema vira um "achado" aberto (um por tipo). O alerta (e-mail/Discord) sai
 * só quando ele abre. Fecha sozinho depois de 5 minutos sem aparecer.
 */
class ServerWatch
{
    public const KINDS = [
        'ddos' => 'Possível ataque DDoS',
        'ip_flood' => 'IP acessando demais',
        'brute_force' => 'Força bruta no login',
        'scan' => 'Varredura procurando falhas',
        'errors_5xx' => 'Muitos erros no servidor (5xx)',
        'syn_flood' => 'Possível SYN flood (conexões presas)',
        'overload' => 'Servidor sobrecarregado',
        'disk' => 'Disco quase cheio',
        'log_unreadable' => 'Agente não consegue ler o log',
        'silent' => 'Agente parou de mandar dados',
    ];

    private const CLOSE_AFTER_MINUTES = 5;

    public const VALIDATION = [
        'agent_version' => 'nullable|string|max:20',
        'hostname' => 'nullable|string|max:255',
        'window_seconds' => 'required|integer|min:1|max:86400',
        'requests' => 'required|integer|min:0',
        'unique_ips' => 'required|integer|min:0',
        'status' => 'nullable|array',
        'status.*' => 'integer|min:0',
        'top_ips' => 'nullable|array|max:20',
        'top_ips.*.ip' => 'required|string|max:64',
        'top_ips.*.count' => 'required|integer|min:0',
        'login_posts' => 'nullable|integer|min:0',
        'login_top' => 'nullable|array|max:20',
        'login_top.*.ip' => 'required|string|max:64',
        'login_top.*.count' => 'required|integer|min:0',
        'scans' => 'nullable|integer|min:0',
        'scan_top' => 'nullable|array|max:20',
        'scan_top.*.ip' => 'required|string|max:64',
        'scan_top.*.count' => 'required|integer|min:0',
        'scan_examples' => 'nullable|array|max:20',
        'scan_examples.*' => 'string|max:300',
        'log_errors' => 'nullable|array|max:20',
        'log_errors.*' => 'string|max:500',
        'system' => 'nullable|array',
        'system.*' => 'nullable|numeric',
    ];

    public function ingest(object $server, array $p, ?string $ip = null): array
    {
        $win = max(1, (int) $p['window_seconds']);
        // janela menor que 1 minuto (agente rodado à mão) não é extrapolada, para não exagerar
        $perMin = 60 / max(60, $win);
        $rpm = (int) round($p['requests'] * $perMin);
        $st = $p['status'] ?? [];
        $sys = $p['system'] ?? [];

        // normal = média das últimas 24h, sem os últimos 15 minutos
        $baseline = DB::selectOne("SELECT avg(rpm)::int AS avg, count(*)::int AS n FROM server_reports
            WHERE server_id=? AND received_at > now() - interval '24 hours' AND received_at < now() - interval '15 minutes'", [$server->id]);

        DB::table('server_reports')->insert([
            'server_id' => $server->id, 'window_seconds' => $win, 'requests' => $p['requests'], 'rpm' => $rpm,
            'unique_ips' => $p['unique_ips'], 's2xx' => $st['2xx'] ?? 0, 's3xx' => $st['3xx'] ?? 0, 's4xx' => $st['4xx'] ?? 0, 's5xx' => $st['5xx'] ?? 0,
            'login_posts' => $p['login_posts'] ?? 0, 'scans' => $p['scans'] ?? 0,
            'load1' => $sys['load1'] ?? null, 'cpus' => $sys['cpus'] ?? null, 'mem_used_pct' => $sys['mem_used_pct'] ?? null,
            'disk_used_pct' => $sys['disk_used_pct'] ?? null, 'connections' => $sys['connections'] ?? null, 'syn_recv' => $sys['syn_recv'] ?? null,
            'top_ips' => json_encode($p['top_ips'] ?? []), 'login_top' => json_encode($p['login_top'] ?? []),
            'scan_top' => json_encode($p['scan_top'] ?? []), 'scan_examples' => json_encode($p['scan_examples'] ?? []),
            'log_errors' => json_encode($p['log_errors'] ?? []),
        ]);
        DB::table('servers')->where('id', $server->id)->update([
            'last_report_at' => now(), 'last_ip' => $ip, 'hostname' => $p['hostname'] ?? null, 'agent_version' => $p['agent_version'] ?? null,
        ]);

        $found = self::detect($p, $rpm, $perMin, $baseline->n >= 60 ? $baseline->avg : null);
        $this->sync($server, $found, false);

        return array_keys($found);
    }

    /**
     * Regras de detecção. Recebe o resumo e devolve os problemas encontrados.
     *
     * @return array<string, array{level:string, message:string, details:array}>
     */
    public static function detect(array $p, int $rpm, float $perMin, ?int $normalRpm): array
    {
        $s = Settings::all();
        $sys = $p['system'] ?? [];
        $f = [];
        $ipList = fn (array $list, float $mult = 1) => implode(', ', array_map(fn ($x) => $x['ip'].' ('.(int) round($x['count'] * $mult).')', array_slice($list, 0, 5)));

        $threshold = $normalRpm ? max($s['ddosMinRpm'], $normalRpm * $s['ddosMultiplier']) : $s['ddosMinRpm'];
        if ($rpm >= $threshold) {
            $f['ddos'] = ['level' => 'critical',
                'message' => "$rpm acessos por minuto".($normalRpm ? " (o normal é ~$normalRpm)" : '')." vindos de {$p['unique_ips']} IPs. Quem mais acessa: ".$ipList($p['top_ips'] ?? [], $perMin),
                'details' => ['rpm' => $rpm, 'normal_rpm' => $normalRpm, 'unique_ips' => $p['unique_ips'], 'top_ips' => $p['top_ips'] ?? []]];
        }

        $flood = array_values(array_filter($p['top_ips'] ?? [], fn ($x) => $x['count'] * $perMin >= $s['ipFloodRpm']));
        if ($flood) {
            $f['ip_flood'] = ['level' => 'warning',
                'message' => 'IP fazendo mais de '.$s['ipFloodRpm'].' acessos por minuto: '.$ipList($flood, $perMin).'. Pode ser robô ou ataque. Se não for conhecido, bloqueie no firewall/Cloudflare.',
                'details' => ['ips' => $flood]];
        }

        $brute = array_values(array_filter($p['login_top'] ?? [], fn ($x) => $x['count'] * $perMin >= $s['loginPerIpRpm']));
        $loginRpm = (int) round(($p['login_posts'] ?? 0) * $perMin);
        if ($brute || $loginRpm >= $s['loginPerIpRpm'] * 5) {
            $f['brute_force'] = ['level' => 'critical',
                'message' => "$loginRpm tentativas de login por minuto".($brute ? '. IPs: '.$ipList($brute, $perMin) : ' vindas de vários IPs').'. Alguém pode estar tentando adivinhar senhas.',
                'details' => ['login_rpm' => $loginRpm, 'ips' => $brute ?: ($p['login_top'] ?? [])]];
        }

        $scan = array_values(array_filter($p['scan_top'] ?? [], fn ($x) => $x['count'] >= $s['scanPerIp']));
        if ($scan) {
            $f['scan'] = ['level' => 'warning',
                'message' => 'Robô procurando falhas (arquivos .env, .git, wp-login, SQL injection...). IPs: '.$ipList($scan).'. Exemplos: '.implode(' | ', array_slice($p['scan_examples'] ?? [], 0, 3)),
                'details' => ['ips' => $scan, 'examples' => $p['scan_examples'] ?? []]];
        }

        $err = $p['status']['5xx'] ?? 0;
        if ($p['requests'] >= 30 && $err / $p['requests'] >= 0.2) {
            $pct = (int) round(100 * $err / $p['requests']);
            $f['errors_5xx'] = ['level' => 'warning', 'message' => "$pct% dos acessos deram erro do servidor (5xx). O site pode estar com defeito ou sobrecarregado.", 'details' => ['pct' => $pct]];
        }

        if (($sys['syn_recv'] ?? 0) >= 100) {
            $f['syn_flood'] = ['level' => 'critical', 'message' => "{$sys['syn_recv']} conexões presas em SYN_RECV. Sinal de ataque SYN flood.", 'details' => ['syn_recv' => $sys['syn_recv']]];
        }

        $load = ! empty($sys['cpus']) && isset($sys['load1']) ? $sys['load1'] / $sys['cpus'] : 0;
        if ($load >= 2 || ($sys['mem_used_pct'] ?? 0) >= 95) {
            $f['overload'] = ['level' => 'warning',
                'message' => 'Servidor no limite: carga '.round($sys['load1'] ?? 0, 1).' para '.($sys['cpus'] ?? '?').' CPU(s), memória em '.($sys['mem_used_pct'] ?? '?').'%.',
                'details' => ['load1' => $sys['load1'] ?? null, 'cpus' => $sys['cpus'] ?? null, 'mem_used_pct' => $sys['mem_used_pct'] ?? null]];
        }
        if (($sys['disk_used_pct'] ?? 0) >= 90) {
            $f['disk'] = ['level' => 'warning', 'message' => "Disco em {$sys['disk_used_pct']}%. Se encher, o site e o banco param.", 'details' => ['disk_used_pct' => $sys['disk_used_pct']]];
        }
        if (! empty($p['log_errors'])) {
            $f['log_unreadable'] = ['level' => 'warning', 'message' => 'O agente não conseguiu ler o log de acesso: '.implode('; ', $p['log_errors']), 'details' => ['errors' => $p['log_errors']]];
        }

        return $f;
    }

    /** Abre, atualiza ou fecha os achados. $onlySilent = rodada do verificador de agente parado. */
    public function sync(object $server, array $found, bool $onlySilent): void
    {
        $open = collect(DB::select('SELECT * FROM server_findings WHERE server_id=? AND ended_at IS NULL', [$server->id]))->keyBy('kind');

        foreach ($found as $kind => $x) {
            if ($o = $open->get($kind)) {
                DB::table('server_findings')->where('id', $o->id)->update([
                    'last_seen_at' => now(), 'seen_count' => DB::raw('seen_count + 1'), 'message' => $x['message'], 'details' => json_encode($x['details']),
                    'level' => $o->level === 'critical' ? 'critical' : $x['level'],
                ]);
                continue;
            }
            $id = DB::table('server_findings')->insertGetId([
                'server_id' => $server->id, 'kind' => $kind, 'level' => $x['level'], 'message' => $x['message'], 'details' => json_encode($x['details']),
            ]);
            $title = self::KINDS[$kind]." em {$server->name}";
            DB::table('events')->insert(['type' => 'server_'.$kind, 'level' => $x['level'], 'message' => "$title: {$x['message']}"]);
            AlertQueue::push('server_attack', ($x['level'] === 'critical' ? '🚨 ' : '🟠 ').$title,
                "Servidor: {$server->name}\n\n{$x['message']}", $x['level'], "server:$id", null, null, 100000, $server->id);
        }

        // fecha o que parou de aparecer
        foreach ($open as $kind => $o) {
            if (isset($found[$kind])) {
                continue;
            }
            $close = $kind === 'silent'
                ? ! $onlySilent // chegou dado do agente: ele voltou
                : ! $onlySilent && strtotime($o->last_seen_at) < time() - self::CLOSE_AFTER_MINUTES * 60;
            if ($close) {
                DB::table('server_findings')->where('id', $o->id)->update(['ended_at' => now()]);
                DB::table('events')->insert(['type' => 'server_'.$kind, 'level' => 'success', 'message' => self::KINDS[$kind]." em {$server->name}: terminou"]);
            }
        }

        $levels = DB::table('server_findings')->where('server_id', $server->id)->whereNull('ended_at')->pluck('level', 'kind');
        [$status, $reason] = match (true) {
            $levels->has('silent') => ['silent', self::KINDS['silent']],
            $levels->contains('critical') => ['attack', self::KINDS[$levels->search('critical')]],
            $levels->isNotEmpty() => ['warning', self::KINDS[$levels->keys()->first()]],
            default => ['ok', null],
        };
        DB::table('servers')->where('id', $server->id)->update(['status' => $status, 'status_reason' => $reason]);
    }

    /** Roda a cada minuto: avisa quando o agente para de mandar dados (servidor caiu ou travou). */
    public function checkSilent(): void
    {
        $minutes = Settings::get('serverSilentMinutes');
        foreach (DB::select('SELECT * FROM servers WHERE active AND last_report_at IS NOT NULL') as $server) {
            $mins = (int) floor((time() - strtotime($server->last_report_at)) / 60);
            $found = $mins >= $minutes ? ['silent' => ['level' => 'critical',
                'message' => "Nenhum dado do agente há $mins minutos. O servidor pode estar fora do ar, travado ou sem internet (ou o cron do agente parou).",
                'details' => ['minutes' => $mins]]] : [];
            if ($found || $server->status === 'silent') {
                $this->sync($server, $found, true);
            }
        }
    }
}
