<?php

namespace App\Monitor;

use Illuminate\Support\Facades\Http;

/** Verifica se o domínio resolve (DNS) e consulta a data de expiração no registro (RDAP: registro.br, Verisign etc). */
class DomainChecker
{
    // segundo nível comuns (ex.: loja.com.br -> o domínio registrado é loja.com.br)
    private const SECOND_LEVEL = ['com', 'net', 'org', 'gov', 'edu', 'art', 'ind', 'eco', 'emp', 'app', 'dev', 'blog', 'tec', 'srv', 'adv', 'med', 'eng', 'arq', 'co', 'ac', 'or', 'ne', 'go', 'mil'];

    public static function registrableDomain(string $host): ?string
    {
        $host = strtolower(trim($host, '.'));
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return null;
        }
        $labels = explode('.', $host);
        $n = count($labels);
        if ($n < 2) {
            return null;
        }
        $tld = $labels[$n - 1];
        if ($n >= 3 && strlen($tld) === 2 && in_array($labels[$n - 2], self::SECOND_LEVEL, true)) {
            return implode('.', array_slice($labels, -3));
        }

        return implode('.', array_slice($labels, -2));
    }

    public function check(string $host, int $warningDays): array
    {
        $domain = self::registrableDomain($host);
        $resolves = (bool) (@dns_get_record($host, DNS_A | DNS_AAAA) ?: @gethostbynamel($host));
        $expiresAt = null;
        $registrar = null;
        $error = null;

        if ($domain) {
            try {
                $res = Http::timeout(10)->accept('application/rdap+json')->get('https://rdap.org/domain/'.urlencode($domain));
                if ($res->successful()) {
                    $data = $res->json();
                    foreach ($data['events'] ?? [] as $ev) {
                        if (($ev['eventAction'] ?? '') === 'expiration') {
                            $expiresAt = date('c', strtotime($ev['eventDate']));
                        }
                    }
                    foreach ($data['entities'] ?? [] as $ent) {
                        if (in_array('registrar', $ent['roles'] ?? [], true)) {
                            foreach ($ent['vcardArray'][1] ?? [] as $v) {
                                if (($v[0] ?? '') === 'fn') {
                                    $registrar = $v[3];
                                }
                            }
                            $registrar ??= $ent['handle'] ?? null;
                        }
                    }
                } elseif ($res->status() === 404) {
                    $error = 'Domínio não registrado';
                } else {
                    $error = 'RDAP respondeu '.$res->status();
                }
            } catch (\Throwable) {
                $error = 'Não foi possível consultar o registro do domínio';
            }
        } else {
            $error = 'Domínio não reconhecido';
        }

        $status = 'unknown';
        if (! $resolves) {
            $status = 'unresolved';
        } elseif ($expiresAt) {
            $days = (strtotime($expiresAt) - time()) / 86400;
            $status = $days < 0 ? 'expired' : ($days <= $warningDays ? 'expiring' : 'ok');
        } else {
            $status = 'ok';
        }

        return compact('domain', 'resolves', 'status', 'error') + ['expires_at' => $expiresAt, 'registrar' => $registrar];
    }
}
