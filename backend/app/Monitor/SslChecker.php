<?php

namespace App\Monitor;

/** Lê o certificado SSL da loja (validade, emissor) e diz se ele é válido. */
class SslChecker
{
    public function check(string $host, int $port = 443, int $timeout = 10): array
    {
        $empty = ['valid_from' => null, 'valid_to' => null, 'issuer' => null, 'subject' => null, 'error' => null];
        try {
            $ip = Ssrf::resolvePublic($host);
        } catch (\Throwable $e) {
            return [...$empty, 'error' => $e->getMessage()];
        }
        $target = (str_contains($ip, ':') ? "[$ip]" : $ip).":$port";

        // 1) lê o certificado sem validar (para conseguir ler até um certificado vencido)
        $ctx = stream_context_create(['ssl' => [
            'capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false,
            'peer_name' => $host, 'SNI_enabled' => true,
        ]]);
        $sock = @stream_socket_client("ssl://$target", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (! $sock) {
            return [...$empty, 'error' => 'Falha ao verificar SSL: '.($errstr ?: 'conexão recusada')];
        }
        $cert = stream_context_get_params($sock)['options']['ssl']['peer_certificate'] ?? null;
        fclose($sock);
        $info = $cert ? openssl_x509_parse($cert) : null;
        if (! $info) {
            return [...$empty, 'error' => 'Certificado não encontrado'];
        }

        // 2) tenta de novo validando de verdade (cadeia + nome do domínio)
        $ctx2 = stream_context_create(['ssl' => [
            'verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true,
        ]]);
        $sock2 = @stream_socket_client("ssl://$target", $e2, $s2, $timeout, STREAM_CLIENT_CONNECT, $ctx2);
        $error = null;
        if (! $sock2) {
            $error = 'Certificado inválido'.($info['validTo_time_t'] < time() ? ' (vencido)' : ' (não confiável ou de outro domínio)');
        } else {
            fclose($sock2);
        }

        return [
            'valid_from' => date('c', $info['validFrom_time_t']),
            'valid_to' => date('c', $info['validTo_time_t']),
            'issuer' => $info['issuer']['O'] ?? $info['issuer']['CN'] ?? null,
            'subject' => $info['subject']['CN'] ?? null,
            'error' => $error,
        ];
    }
}
