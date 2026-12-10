<?php

namespace App\Monitor;

/**
 * Faz a requisição HTTP/HTTPS com cURL, segue redirecionamentos manualmente
 * (cada salto é validado contra SSRF) e mede o tempo de resposta.
 */
class HttpChecker
{
    private const MAX_REDIRECTS = 5;
    private const MAX_BODY = 2 * 1024 * 1024;
    private const USER_AGENT = 'Monitorly/1.0 (+https://www.futurasistemas.com.br)';

    public function check(string $url, int $timeoutMs): HttpResult
    {
        $redirects = [];
        $started = microtime(true);
        $deadline = $started + $timeoutMs / 1000;
        $current = $url;

        try {
            Ssrf::validateUrl($current);
        } catch (\Throwable $e) {
            return new HttpResult(false, null, null, $url, [], 'blocked', $e->getMessage());
        }

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            try {
                $u = Ssrf::validateUrl($current);
                $ip = Ssrf::resolvePublic($u['host']);
            } catch (DnsException $e) {
                return new HttpResult(false, null, null, $current, $redirects, 'dns', $e->getMessage());
            } catch (\Throwable $e) {
                return new HttpResult(false, null, null, $current, $redirects, 'blocked', $e->getMessage());
            }

            $remainingMs = max(1000, (int) (($deadline - microtime(true)) * 1000));
            [$status, $location, $errno, $error, $body, $ctype] = $this->request($current, $u['host'], $u['port'], $ip, $remainingMs);
            $ms = (int) round((microtime(true) - $started) * 1000);

            if ($errno) {
                [$type, $msg] = $this->mapError($errno, $error);

                return new HttpResult(false, null, $type === 'timeout' ? $ms : null, $current, $redirects, $type, $msg);
            }

            if ($status >= 300 && $status < 400 && $location) {
                if ($hop === self::MAX_REDIRECTS) {
                    return new HttpResult(false, $status, $ms, $current, $redirects, 'too_many_redirects', 'Redirecionamentos demais');
                }
                $next = $this->resolveLocation($current, $location);
                try {
                    Ssrf::validateUrl($next);
                } catch (\Throwable $e) {
                    return new HttpResult(false, $status, $ms, $next, $redirects, 'blocked', $e->getMessage());
                }
                $redirects[] = $next;
                $current = $next;

                continue;
            }

            $type = null;
            $msg = null;
            if ($status >= 500) {
                $type = 'http_5xx';
                $msg = "Servidor respondeu com erro $status";
            } elseif ($status >= 400) {
                $type = 'http_4xx';
                $msg = "Página respondeu com erro $status";
            }

            return new HttpResult(true, $status, $ms, $current, $redirects, $type, $msg, $body, $ctype);
        }

        return new HttpResult(false, null, null, $current, $redirects, 'unknown', 'Erro desconhecido');
    }

    /** @return array{0:int,1:?string,2:int,3:string,4:string,5:?string} */
    private function request(string $url, string $host, int $port, string $ip, int $timeoutMs): array
    {
        $ch = curl_init($url);
        $location = null;
        $bytes = 0;
        $body = '';
        $pinned = str_contains($ip, ':') ? "[$ip]" : $ip;
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_NOBODY => false,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => ['Accept: text/html,*/*'],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => ["$host:$port:$pinned"], // conecta no IP já validado
            CURLOPT_NOSIGNAL => true,
            CURLOPT_PROXY => '', // nunca usar proxy para as checagens
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$location) {
                if (stripos($line, 'location:') === 0) {
                    $location = trim(substr($line, 9));
                }

                return strlen($line);
            },
            CURLOPT_ENCODING => '', // aceita gzip/br e devolve o HTML já descompactado
            CURLOPT_WRITEFUNCTION => function ($ch, $data) use (&$bytes, &$body) {
                $bytes += strlen($data);
                if ($bytes > self::MAX_BODY) {
                    return 0; // para de baixar páginas enormes
                }
                $body .= $data; // guardado para o alerta de mudança estranha na página

                return strlen($data);
            },
        ]);
        curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $ctype = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: null;
        if ($errno === CURLE_WRITE_ERROR && $status > 0) {
            $errno = 0; // abortamos de propósito por causa do tamanho
        }

        return [$status, $location, $errno, $error, $body, $ctype];
    }

    private function mapError(int $errno, string $error): array
    {
        return match (true) {
            $errno === CURLE_OPERATION_TIMEDOUT => ['timeout', 'Tempo limite excedido (timeout)'],
            $errno === CURLE_COULDNT_RESOLVE_HOST => ['dns', 'Domínio não encontrado (falha de DNS)'],
            in_array($errno, [CURLE_SSL_CONNECT_ERROR, 51, CURLE_SSL_CERTPROBLEM, CURLE_SSL_CIPHER, CURLE_SSL_CACERT, 77, 80, 82, 83, 90, 91], true)
                => ['ssl', 'Erro de certificado SSL ('.$error.')'],
            in_array($errno, [CURLE_COULDNT_CONNECT, CURLE_RECV_ERROR, CURLE_SEND_ERROR, CURLE_GOT_NOTHING], true)
                => ['connection', 'Falha de conexão ('.$error.')'],
            default => ['unknown', $error ?: 'Erro desconhecido'],
        };
    }

    private function resolveLocation(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $b = parse_url($base);
        $origin = $b['scheme'].'://'.$b['host'].(isset($b['port']) ? ':'.$b['port'] : '');
        if (str_starts_with($location, '//')) {
            return $b['scheme'].':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }
        $path = $b['path'] ?? '/';
        $dir = substr($path, 0, strrpos($path, '/') + 1);

        return $origin.$dir.$location;
    }
}
