<?php
/**
 * Agente do Monitorly para o servidor do e-commerce.
 *
 * Roda pelo cron a cada minuto. Lê só as linhas NOVAS do log de acesso do Nginx/Apache
 * (formato "combined", o padrão dos dois), junta os números e manda um resumo para o Monitorly:
 * acessos, IPs que mais acessam, tentativas de login, varreduras/ataques na URL, erros,
 * uso de CPU, memória, disco e conexões abertas.
 *
 * Não manda o log inteiro nem dados de clientes: só contagens e os IPs que mais acessaram.
 *
 * Instalação: veja o README do Monitorly (seção "Servidor principal").
 * Funciona com PHP 7.4 ou mais novo, sem nenhuma dependência.
 */

const AGENT_VERSION = '1.0';
const MAX_READ_BYTES = 200 * 1024 * 1024; // lê no máximo 200 MB por rodada

// Caminhos que contam como tentativa de login (POST). Dá para mudar no agent.ini (login_paths).
const DEFAULT_LOGIN_PATHS = '#(login|logon|signin|sign-in|entrar|auth|wp-login\.php|xmlrpc\.php|/admin|/painel|/minha-conta|/customer/account)#i';

// Pedidos típicos de robôs procurando falhas, e tentativas de ataque escritas na URL
const SCAN_PATTERNS = '#(\.env\b|/\.git|/\.svn|/\.aws|/\.ssh|wp-login\.php|wp-admin|xmlrpc\.php|wp-content|wp-includes|phpmyadmin|/pma/|adminer|/vendor/phpunit|eval-stdin|/cgi-bin/|\.(sql|bak|old|backup|swp|zip|tar|gz)(\?|$)|/etc/passwd|\.\./|%2e%2e|union(\s|%20|\+)+select|select(\s|%20|\+).+from|sleep\(|benchmark\(|information_schema|<script|%3cscript|javascript:|onerror=|base64_decode|/shell|cmd=|exec=|\$\{jndi)#i';

$dir = __DIR__;
$cfgFile = getenv('MONITORLY_AGENT_CONFIG') ?: $dir.'/agent.ini';
$cfg = is_file($cfgFile) ? parse_ini_file($cfgFile) : [];
$url = rtrim((string) ($cfg['url'] ?? getenv('MONITORLY_URL') ?: ''), '/');
$token = (string) ($cfg['token'] ?? getenv('MONITORLY_TOKEN') ?: '');
$logs = array_filter(array_map('trim', explode(',', (string) ($cfg['access_logs'] ?? '/var/log/nginx/access.log'))));
$loginPaths = (string) ($cfg['login_paths'] ?? DEFAULT_LOGIN_PATHS);
$stateFile = (string) ($cfg['state_file'] ?? $dir.'/agent-state.json');
$dryRun = in_array('--dry-run', $argv ?? [], true);

if (! $dryRun && ($url === '' || $token === '')) {
    fwrite(STDERR, "Configure url e token em $cfgFile\n");
    exit(1);
}

$state = is_file($stateFile) ? (json_decode((string) file_get_contents($stateFile), true) ?: []) : [];
$now = time();
$window = isset($state['last_run']) ? max(1, min(3600, $now - (int) $state['last_run'])) : 60;

$t = [
    'requests' => 0, 'bytes' => 0, 'status' => ['2xx' => 0, '3xx' => 0, '4xx' => 0, '5xx' => 0],
    'ips' => [], 'login' => [], 'scan' => [], 'scan_examples' => [], 'log_errors' => [],
];
$re = '/^(\S+) \S+ \S+ \[[^\]]+\] "(\S+) (\S+)[^"]*" (\d{3}) (\d+|-)/';

foreach ($logs as $log) {
    if (! is_readable($log)) {
        $t['log_errors'][] = "sem permissão ou não existe: $log";
        continue;
    }
    clearstatcache(true, $log);
    $st = stat($log);
    $prev = $state['logs'][$log] ?? null;
    $offset = 0;
    if ($prev === null) {
        $offset = $st['size']; // primeira vez: começa do fim (não reprocessa o histórico)
    } elseif ((int) $prev['inode'] === (int) $st['ino'] && $st['size'] >= (int) $prev['offset']) {
        $offset = (int) $prev['offset'];
    } // senão: o log foi trocado (logrotate), lê o novo desde o começo

    $fh = fopen($log, 'rb');
    if (! $fh) {
        continue;
    }
    fseek($fh, $offset);
    $read = 0;
    while (($line = fgets($fh)) !== false) {
        if (substr($line, -1) !== "\n") {
            break; // linha ainda sendo escrita: lê na próxima rodada
        }
        $read += strlen($line);
        if (preg_match($re, $line, $m)) {
            [, $ip, $method, $path, $code, $bytes] = $m;
            $t['requests']++;
            $t['bytes'] += $bytes === '-' ? 0 : (int) $bytes;
            $t['status'][$code[0].'xx'] = ($t['status'][$code[0].'xx'] ?? 0) + 1;
            $t['ips'][$ip] = ($t['ips'][$ip] ?? 0) + 1;
            if ($method === 'POST' && preg_match($loginPaths, $path)) {
                $t['login'][$ip] = ($t['login'][$ip] ?? 0) + 1;
            }
            if (preg_match(SCAN_PATTERNS, urldecode($path)) || preg_match(SCAN_PATTERNS, $path)) {
                $t['scan'][$ip] = ($t['scan'][$ip] ?? 0) + 1;
                if (count($t['scan_examples']) < 8) {
                    $t['scan_examples'][] = substr("$method ".strtok($path, '?').(strpos($path, '?') !== false ? '?…' : ''), 0, 120);
                }
            }
        }
        if ($read >= MAX_READ_BYTES) {
            break;
        }
    }
    $state['logs'][$log] = ['inode' => $st['ino'], 'offset' => $offset + $read];
    fclose($fh);
}

function top(array $counts, int $n = 10): array
{
    arsort($counts);
    $out = [];
    foreach (array_slice($counts, 0, $n, true) as $ip => $c) {
        $out[] = ['ip' => (string) $ip, 'count' => $c];
    }

    return $out;
}

function system_info(): array
{
    $s = ['load1' => null, 'load5' => null, 'cpus' => null, 'mem_used_pct' => null, 'disk_used_pct' => null, 'connections' => null, 'syn_recv' => null];
    $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;
    if ($load) {
        $s['load1'] = round($load[0], 2);
        $s['load5'] = round($load[1], 2);
    }
    $cpu = @file_get_contents('/proc/cpuinfo');
    if ($cpu) {
        $s['cpus'] = max(1, preg_match_all('/^processor\s*:/m', $cpu));
    }
    $mem = @file_get_contents('/proc/meminfo');
    if ($mem && preg_match('/MemTotal:\s+(\d+)/', $mem, $a) && preg_match('/MemAvailable:\s+(\d+)/', $mem, $b) && $a[1] > 0) {
        $s['mem_used_pct'] = round(100 * (1 - $b[1] / $a[1]), 1);
    }
    $total = @disk_total_space('/');
    $free = @disk_free_space('/');
    if ($total) {
        $s['disk_used_pct'] = round(100 * (1 - $free / $total), 1);
    }
    // conexões TCP: 01 = estabelecida, 03 = SYN_RECV (muitas = possível SYN flood)
    foreach (['/proc/net/tcp', '/proc/net/tcp6'] as $f) {
        $lines = @file($f);
        if (! $lines) {
            continue;
        }
        array_shift($lines);
        foreach ($lines as $l) {
            $p = preg_split('/\s+/', trim($l));
            if (($p[3] ?? '') === '01') {
                $s['connections'] = ($s['connections'] ?? 0) + 1;
            } elseif (($p[3] ?? '') === '03') {
                $s['syn_recv'] = ($s['syn_recv'] ?? 0) + 1;
            }
        }
        $s['connections'] = $s['connections'] ?? 0;
        $s['syn_recv'] = $s['syn_recv'] ?? 0;
    }

    return $s;
}

$payload = [
    'agent_version' => AGENT_VERSION,
    'hostname' => gethostname(),
    'window_seconds' => $window,
    'requests' => $t['requests'],
    'bytes' => $t['bytes'],
    'unique_ips' => count($t['ips']),
    'status' => $t['status'],
    'top_ips' => top($t['ips']),
    'login_posts' => array_sum($t['login']),
    'login_top' => top($t['login'], 5),
    'scans' => array_sum($t['scan']),
    'scan_top' => top($t['scan'], 5),
    'scan_examples' => $t['scan_examples'],
    'log_errors' => $t['log_errors'],
    'system' => system_info(),
];

if ($dryRun) {
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

$body = json_encode($payload);
$headers = ['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer '.$token];
$ok = false;
$err = '';
if (function_exists('curl_init')) {
    $ch = curl_init($url.'/api/agent/report');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $ok = $code >= 200 && $code < 300;
    $err = $ok ? '' : "HTTP $code ".curl_error($ch).' '.substr((string) $res, 0, 200);
} else {
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body, 'timeout' => 20, 'ignore_errors' => true]]);
    $res = @file_get_contents($url.'/api/agent/report', false, $ctx);
    $ok = isset($http_response_header[0]) && preg_match('# 2\d\d #', $http_response_header[0]);
    $err = $ok ? '' : ($http_response_header[0] ?? 'sem resposta').' '.substr((string) $res, 0, 200);
}

if (! $ok) {
    // não avança a posição do log: na próxima rodada manda tudo junto
    fwrite(STDERR, date('c')." falha ao enviar para o Monitorly: $err\n");
    exit(2);
}
$state['last_run'] = $now;
file_put_contents($stateFile, json_encode($state), LOCK_EX);
