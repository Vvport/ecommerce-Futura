<?php

namespace App\ClientPanel;

use App\Replication\Replication;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Dados do painel do cliente (mostrado dentro do admin do e-commerce).
 * Só domínio, SSL e replicação: nada de IP, incidentes, logs, mensagens de erro ou dados internos.
 */
class ClientPanel
{
    /** Dias antes do vencimento em que o painel já mostra "vence em breve". */
    public const WARN_DAYS = 30;

    public static function build(int $clientId): ?array
    {
        $client = DB::selectOne('SELECT id, external_id, name FROM clients WHERE id=?', [$clientId]);
        if (! $client) {
            return null;
        }
        $stores = DB::select(<<<'SQL'
            SELECT external_id, name, url, ssl_valid_to, ssl_error, ssl_checked_at, domain_name, domain_expires_at, domain_checked_at
            FROM stores WHERE client_id=? AND active ORDER BY name
        SQL, [$client->id]);

        return [
            'client' => $client->name,
            'generatedAt' => now()->toIso8601String(),
            'stores' => array_map(fn ($s) => [
                'externalId' => $s->external_id,
                'name' => $s->name,
                'site' => parse_url($s->url, PHP_URL_HOST) ?: $s->url,
                'domain' => [
                    'name' => $s->domain_name ?: preg_replace('/^www\./i', '', parse_url($s->url, PHP_URL_HOST) ?: ''),
                    ...self::expiry($s->domain_expires_at, $s->domain_checked_at),
                ],
                'ssl' => self::ssl($s),
                'replication' => Replication::forStore($client->external_id, $s->external_id),
            ], $stores),
        ];
    }

    /** state: ok | expiring | expired | unknown, com a data e quantos dias faltam. */
    private static function expiry(?string $expiresAt, ?string $checkedAt): array
    {
        if (! $expiresAt) {
            return ['state' => 'unknown', 'expiresAt' => null, 'daysLeft' => null, 'checkedAt' => self::iso($checkedAt)];
        }
        $exp = CarbonImmutable::parse($expiresAt);
        $days = (int) floor(now()->diffInDays($exp, false));
        $state = match (true) {
            $exp->isPast() => 'expired',
            $days <= self::WARN_DAYS => 'expiring',
            default => 'ok',
        };

        return ['state' => $state, 'expiresAt' => $exp->toIso8601String(), 'daysLeft' => $days, 'checkedAt' => self::iso($checkedAt)];
    }

    /** Igual a expiry(), mais "none" (loja sem HTTPS) e "invalid" (não confiável / de outro domínio). */
    private static function ssl(object $s): array
    {
        if ($s->ssl_error === 'Loja sem HTTPS') {
            return ['state' => 'none', 'expiresAt' => null, 'daysLeft' => null, 'checkedAt' => self::iso($s->ssl_checked_at)];
        }
        $r = self::expiry($s->ssl_valid_to, $s->ssl_checked_at);
        if ($s->ssl_error && $r['state'] !== 'expired') {
            $r['state'] = 'invalid'; // o texto do erro não vai para o cliente
        }

        return $r;
    }

    private static function iso(?string $d): ?string
    {
        return $d ? CarbonImmutable::parse($d)->toIso8601String() : null;
    }
}
