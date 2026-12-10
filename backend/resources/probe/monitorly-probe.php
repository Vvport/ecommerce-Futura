<?php
/**
 * Sonda do Monitorly (teste de outros lugares).
 *
 * Instale em uma máquina em OUTRA cidade ou OUTRA internet (um VPS barato, por exemplo).
 * Ela pergunta ao Monitorly quais lojas testar, testa e manda o resultado.
 *
 * - Quando o servidor principal vê uma loja fora do ar, o Monitorly pede para as sondas
 *   confirmarem. A loja só fica Offline se a maioria dos locais também não conseguir acessar.
 * - Fora isso, a sonda testa cada loja de tempos em tempos (para mostrar na tela da loja).
 *
 * Roda pelo cron a cada minuto (fica ~55 segundos ativa, perguntando a cada 10 segundos).
 * Precisa de PHP 7.4 ou mais novo com a extensão curl (apt install php-cli php-curl).
 *
 *   php monitorly-probe.php --test   testa a ligação e algumas lojas, sem mandar nada
 *   php monitorly-probe.php          rodada normal (é o que o cron chama)
 *   php monitorly-probe.php --loop   fica rodando para sempre (para usar com systemd)
 */

const PROBE_VERSION = '1.0';
const MAX_BODY = 256 * 1024;          // lê no máximo 256 KB da página (só precisamos saber se respondeu)
const ALLOWED_PORTS = [80, 443, 8080, 8443];

$dir = __DIR__;
$cfgFile = getenv('MONITORLY_PROBE_CONFIG') ?: $dir.'/probe.ini';
$cfg = is_file($cfgFile) ? parse_ini_file($cfgFile) : [];
$url = rtrim((string) ($cfg['url'] ?? getenv('MONITORLY_URL') ?: ''), '/');
$token = (string) ($cfg['token'] ?? getenv('MONITORLY_TOKEN') ?: '');
$parallel = max(1, min(50, (int) ($cfg['parallel'] ?? 10)));
$maxRoutine = max(1, min(200, (int) ($cfg['max_per_round'] ?? 50)));
$allowPrivate = filter_var($cfg['allow_private'] ?? false, FILTER_VALIDATE_BOOLEAN);
$runSeconds = max(10, min(600, (int) ($cfg['run_seconds'] ?? 55)));
$args = $argv ?? [];
$test = in_array('--test', $args, true);
$loop = in_array('--loop', $args, true);

if (! function_exists('curl_init')) {
    fwrite(STDERR, "Falta a extensão curl do PHP (apt install php-curl)\n");
    exit(1);
}
if ($url === '' || $token === '') {
    fwrite(STDERR, "Configure url e token em $cfgFile\n");
    exit(1);
}

// Evita duas rodadas ao mesmo tempo (o cron chama a cada minuto)
$lock = fopen((string) ($cfg['lock_file'] ?? $dir.'/probe.lock'), 'c');
if (! $test && (! $lock || ! flock($lock, LOCK_EX | LOCK_NB))) {
    exit(0);
}

function cut(string $s, int $n): string
{
    return function_exists('mb_substr') ? mb_substr($s, 0, $n) : substr($s, 0, $n);
}

function say(string $msg): void
{
    echo '['.date('Y-m-d H:i:s').'] '.$msg."\n";
}

/** Chamada para o Monitorly. */
function api(string $method, string $url, string $token, ?array $body = null): ?array
{
    $ch = curl_init($url);
    $headers = ['Authorization: Bearer '.$token, 'Accept: application/json', 'X-Probe-Version: '.PROBE_VERSION];
    $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_USERAGENT => 'Monitorly-Probe/'.PROBE_VERSION];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE);
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($res === false || $code >= 400) {
        $hint = $code === 401 ? ' (token errado: gere outro em Locais de teste)' : ($code === 403 ? ' (sonda desativada no Monitorly)' : '');
        say("ERRO ao falar com o Monitorly: ".($res === false ? $err : "HTTP $code").$hint);

        return null;
    }

    return json_decode((string) $res, true) ?: [];
}

/** Descobre o IP da loja e bloqueia endereços internos (não deixa a sonda ser usada para acessar a rede local). */
function resolveTarget(string $storeUrl, bool $allowPrivate): array
{
    $u = parse_url($storeUrl);
    $scheme = strtolower($u['scheme'] ?? '');
    $host = $u['host'] ?? '';
    if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
        return ['error' => ['blocked', 'Endereço inválido']];
    }
    $port = (int) ($u['port'] ?? ($scheme === 'https' ? 443 : 80));
    if (! $allowPrivate && ! in_array($port, ALLOWED_PORTS, true)) {
        return ['error' => ['blocked', "Porta $port não permitida"]];
    }
    $bare = trim($host, '[]');
    if (filter_var($bare, FILTER_VALIDATE_IP)) {
        $ips = [$bare];
    } else {
        $ips = @gethostbynamel($host) ?: [];
        if (! $ips) {
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $r) {
                $ips[] = $r['ipv6'];
            }
        }
    }
    if (! $ips) {
        return ['error' => ['dns', 'Domínio não resolve (DNS)']];
    }
    foreach ($ips as $ip) {
        if ($allowPrivate || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return ['host' => $bare, 'port' => $port, 'ip' => $ip];
        }
    }

    return ['error' => ['blocked', 'Endereço interno bloqueado']];
}

/**
 * Testa várias lojas ao mesmo tempo. Não segue redirecionamento: qualquer resposta
 * abaixo de 500 conta como "acessou" (os detalhes ficam com o servidor principal).
 *
 * @return array<int, array> resultado por id da loja
 */
function checkAll(array $tasks, int $parallel, bool $allowPrivate): array
{
    $out = [];
    $queue = [];
    foreach ($tasks as $t) {
        $target = resolveTarget($t['url'], $allowPrivate);
        if (isset($target['error'])) {
            $out[$t['id']] = ['http_code' => null, 'response_ms' => null, 'error_type' => $target['error'][0], 'error_message' => $target['error'][1]];
        } else {
            $queue[] = [$t, $target];
        }
    }
    $mh = curl_multi_init();
    $running = [];
    $bodies = [];
    $add = function () use (&$queue, &$running, &$bodies, $mh) {
        [$t, $target] = array_shift($queue);
        $ch = curl_init($t['url']);
        $id = (int) $t['id'];
        $bodies[$id] = 0;
        $ip = strpos($target['ip'], ':') !== false ? '['.$target['ip'].']' : $target['ip'];
        $timeout = max(2000, min(60000, (int) ($t['timeout_ms'] ?? 10000)));
        curl_setopt_array($ch, [
            CURLOPT_RESOLVE => [$target['host'].':'.$target['port'].':'.$ip],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_TIMEOUT_MS => $timeout,
            CURLOPT_CONNECTTIMEOUT_MS => min($timeout, 10000),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; Monitorly-Probe/'.PROBE_VERSION.')',
            CURLOPT_HTTPHEADER => ['Accept: text/html,*/*'],
            CURLOPT_WRITEFUNCTION => function ($ch, $data) use (&$bodies, $id) {
                $bodies[$id] += strlen($data);

                return $bodies[$id] > MAX_BODY ? 0 : strlen($data); // já chega: corta o download
            },
        ]);
        curl_multi_add_handle($mh, $ch);
        $running[(int) $id] = $ch;
    };
    while ($queue && count($running) < $parallel) {
        $add();
    }
    while ($running) {
        curl_multi_exec($mh, $active);
        if (curl_multi_select($mh, 1.0) === -1) {
            usleep(50000);
        }
        while ($info = curl_multi_info_read($mh)) {
            $ch = $info['handle'];
            $id = array_search($ch, $running, true);
            $errno = $info['result'];
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $ms = (int) round(curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000);
            if ($code > 0 && ($errno === CURLE_OK || $errno === 23 /* cortamos o download */)) {
                $out[$id] = ['http_code' => $code, 'response_ms' => $ms, 'error_type' => null, 'error_message' => $code >= 500 ? "Erro HTTP $code" : null];
            } else {
                $msg = curl_error($ch) ?: curl_strerror($errno);
                $type = 'connection';
                if ($errno === 28) {
                    $type = 'timeout';
                    $msg = "Tempo esgotado ($ms ms)";
                } elseif ($errno === 6) {
                    $type = 'dns';
                    $msg = 'Domínio não resolve (DNS)';
                } elseif (in_array($errno, [35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91], true)) {
                    $type = 'ssl';
                    $msg = "Erro de SSL: $msg";
                } elseif ($errno === 7) {
                    $msg = "Falha de conexão: $msg";
                }
                $out[$id] = ['http_code' => $code ?: null, 'response_ms' => $ms, 'error_type' => $type, 'error_message' => cut($msg, 300)];
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            unset($running[$id]);
            if ($queue) {
                $add();
            }
        }
    }
    curl_multi_close($mh);

    return $out;
}

/** Testa e, se falhar, tenta de novo uma vez (evita voto errado por uma falha passageira). */
function checkWithRetry(array $tasks, int $parallel, bool $allowPrivate): array
{
    $res = checkAll($tasks, $parallel, $allowPrivate);
    $failed = array_values(array_filter($tasks, function ($t) use ($res) {
        $r = $res[$t['id']] ?? null;

        return $r && $r['error_type'] !== 'blocked' && ($r['error_type'] !== null || $r['http_code'] >= 500);
    }));
    if ($failed) {
        sleep(3);
        foreach (checkAll($failed, $parallel, $allowPrivate) as $id => $r) {
            $res[$id] = $r;
        }
    }

    return $res;
}

function toPayload(array $res, string $purpose): array
{
    $out = [];
    foreach ($res as $id => $r) {
        $out[] = ['store_id' => (int) $id, 'purpose' => $purpose] + $r;
    }

    return $out;
}

$deadline = time() + $runSeconds;
do {
    $start = microtime(true);
    $tasks = api('GET', "$url/api/probe/tasks?max=$maxRoutine", $token);
    if ($tasks === null) {
        if ($test || (! $loop && time() + 10 >= $deadline)) {
            exit(1);
        }
        sleep(10);
        continue;
    }
    $confirm = $tasks['confirm'] ?? [];
    $routine = $tasks['routine'] ?? [];
    $poll = max(5, (int) ($tasks['poll_seconds'] ?? 10));

    if ($test) {
        say('Ligação com o Monitorly OK. Confirmações pendentes: '.count($confirm).'. Lojas na fila de rotina: '.count($routine).'.');
        $sample = array_slice(array_merge($confirm, $routine), 0, 5);
        foreach (checkAll($sample, $parallel, $allowPrivate) as $id => $r) {
            $t = current(array_filter($sample, fn ($x) => (int) $x['id'] === (int) $id));
            say(sprintf('  %-50s %s', $t['url'], $r['error_type'] ? 'FALHOU: '.$r['error_message'] : "HTTP {$r['http_code']} em {$r['response_ms']} ms"));
        }
        say('Teste terminado (nada foi enviado). Se está tudo certo, coloque no cron.');
        exit(0);
    }

    if ($confirm) {
        $res = checkWithRetry($confirm, $parallel, $allowPrivate);
        $sent = api('POST', "$url/api/probe/results", $token, ['results' => toPayload($res, 'confirm')]);
        $down = count(array_filter($res, fn ($r) => $r['error_type'] !== null || $r['http_code'] >= 500));
        say('Confirmação de '.count($res)." loja(s): $down fora do ar daqui".($sent ? " · decididas: {$sent['decided']}" : ''));
    }
    if ($routine) {
        $res = checkAll($routine, $parallel, $allowPrivate);
        foreach (array_chunk(toPayload($res, 'routine'), 300) as $chunk) {
            api('POST', "$url/api/probe/results", $token, ['results' => $chunk]);
        }
        say('Rotina: '.count($res).' loja(s) testada(s)');
    }

    $wait = $poll - (microtime(true) - $start);
    if (! $loop && time() + max(0, $wait) >= $deadline) {
        break; // a próxima rodada do cron continua
    }
    if ($wait > 0) {
        usleep((int) ($wait * 1000000));
    }
} while (true);
