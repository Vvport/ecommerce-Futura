<?php

namespace App\Monitor;

/**
 * Regras de status:
 * - OFFLINE: falhou em todas as tentativas (timeout, DNS, conexão, SSL inválido, erro 5xx...).
 * - INSTÁVEL: respondeu, mas lento, com erro 4xx, redirecionou para outro domínio
 *   ou só funcionou depois de nova tentativa (erro intermitente).
 * - ONLINE: respondeu normalmente dentro do limite de tempo.
 */
class Classifier
{
    public const LABELS = [
        'timeout' => 'Timeout',
        'dns' => 'Falha de DNS',
        'connection' => 'Falha de conexão',
        'ssl' => 'Erro de SSL',
        'http_4xx' => 'Erro HTTP 4xx',
        'http_5xx' => 'Erro HTTP 5xx',
        'too_many_redirects' => 'Redirecionamentos demais',
        'unexpected_redirect' => 'Redirecionamento inesperado',
        'blocked' => 'URL bloqueada',
        'slow' => 'Lentidão',
        'intermittent' => 'Erro intermitente',
        'unknown' => 'Erro desconhecido',
    ];

    private const OFFLINE_TYPES = ['timeout', 'dns', 'connection', 'ssl', 'http_5xx', 'too_many_redirects', 'blocked', 'unknown'];

    /**
     * @param  HttpResult[]  $attempts
     * @return array{status:string, errorType:?string, reason:string}
     */
    public static function classify(array $attempts, string $requestedUrl, int $slowThresholdMs): array
    {
        $last = end($attempts);
        $n = count($attempts);

        if ($last->isFailure()) {
            $type = in_array($last->errorType, self::OFFLINE_TYPES, true) ? $last->errorType : 'unknown';

            return ['status' => 'offline', 'errorType' => $type, 'reason' => ($last->errorMessage ?? 'Falha').($n > 1 ? " (confirmado após $n tentativas)" : '')];
        }
        if ($last->errorType === 'http_4xx') {
            return ['status' => 'unstable', 'errorType' => 'http_4xx', 'reason' => $last->errorMessage ?? "Erro {$last->httpCode}"];
        }
        if ($last->redirects && ! self::sameSite($requestedUrl, $last->finalUrl)) {
            return ['status' => 'unstable', 'errorType' => 'unexpected_redirect', 'reason' => "Redirecionou para outro domínio: {$last->finalUrl}"];
        }
        if ($n > 1) {
            return ['status' => 'unstable', 'errorType' => 'intermittent', 'reason' => 'Erro intermitente: falhou '.($n - 1).'x antes de responder ('.($attempts[0]->errorMessage ?? 'falha').')'];
        }
        if ($last->responseMs !== null && $last->responseMs > $slowThresholdMs) {
            return ['status' => 'unstable', 'errorType' => 'slow', 'reason' => "Lentidão: {$last->responseMs} ms (limite {$slowThresholdMs} ms)"];
        }

        return ['status' => 'online', 'errorType' => null, 'reason' => 'Funcionando normalmente'];
    }

    private static function sameSite(string $a, string $b): bool
    {
        $strip = fn ($u) => preg_replace('/^www\./', '', strtolower((string) parse_url($u, PHP_URL_HOST)));

        return $strip($a) !== '' && $strip($a) === $strip($b);
    }
}
