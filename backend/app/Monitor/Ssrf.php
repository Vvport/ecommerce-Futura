<?php

namespace App\Monitor;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Proteção contra SSRF: o monitor só pode acessar endereços públicos da internet.
 * Bloqueia localhost, redes internas (10.x, 192.168.x, 172.16-31.x), link-local
 * (169.254.x, onde ficam metadados de nuvem), CGNAT, multicast etc.
 * A checagem é feita no IP já resolvido e a conexão usa esse mesmo IP
 * (CURLOPT_RESOLVE), o que impede o truque de "DNS rebinding".
 */
class Ssrf
{
    private const BLOCKED = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24',
        '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4', '255.255.255.255/32',
        '::/128', '::1/128', '64:ff9b::/96', '100::/64', '2001::/32', '2001:db8::/32', '2002::/16', 'fc00::/7', 'fe80::/10', 'ff00::/8',
    ];

    public const ALLOWED_PORTS = [80, 443, 8080, 8443];

    public static function allowPrivate(): bool
    {
        return (bool) config('monitorly.allow_private_targets');
    }

    public static function isPublicIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        // IPv6 que embute IPv4 (::ffff:127.0.0.1)
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
            $ip = $m[1];
        }

        return ! IpUtils::checkIp($ip, self::BLOCKED);
    }

    /** Valida a URL e devolve as partes. Lança exceção se não for permitida. */
    public static function validateUrl(string $raw): array
    {
        $parts = parse_url($raw);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            throw new \InvalidArgumentException('URL inválida');
        }
        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new \InvalidArgumentException('Apenas http e https são permitidos');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('A URL não pode conter usuário/senha');
        }
        $port = $parts['port'] ?? null;
        if ($port !== null && ! self::allowPrivate() && ! in_array($port, self::ALLOWED_PORTS, true)) {
            throw new \InvalidArgumentException('Porta não permitida (use 80, 443, 8080 ou 8443)');
        }
        $host = strtolower(trim($parts['host'], '[]'));
        if (! self::allowPrivate()) {
            if (filter_var($host, FILTER_VALIDATE_IP) && ! self::isPublicIp($host)) {
                throw new SsrfException('Endereço interno não permitido');
            }
            if (preg_match('/^(localhost|.*\.local|.*\.internal|.*\.localhost)$/', $host)) {
                throw new SsrfException('Endereço interno não permitido');
            }
        }

        return [
            'scheme' => $scheme,
            'host' => $host,
            'port' => $port ?? ($scheme === 'https' ? 443 : 80),
        ];
    }

    /** Resolve o domínio e garante que todos os IPs são públicos. Devolve o IP escolhido. */
    public static function resolvePublic(string $host): string
    {
        $host = trim($host, '[]');
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            $ips = [];
            $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
            foreach ($records as $r) {
                if (! empty($r['ip'])) {
                    $ips[] = $r['ip'];
                } elseif (! empty($r['ipv6'])) {
                    $ips[] = $r['ipv6'];
                }
            }
            if (! $ips) {
                // fallback (ex.: /etc/hosts)
                $ips = @gethostbynamel($host) ?: [];
            }
        }
        if (! $ips) {
            throw new DnsException('Domínio não encontrado (falha de DNS)');
        }
        if (! self::allowPrivate()) {
            foreach ($ips as $ip) {
                if (! self::isPublicIp($ip)) {
                    throw new SsrfException("Domínio aponta para endereço interno ($ip)");
                }
            }
        }
        // prefere IPv4
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $ip;
            }
        }

        return $ips[0];
    }
}
