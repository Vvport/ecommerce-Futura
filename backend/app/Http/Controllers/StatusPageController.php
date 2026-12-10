<?php

namespace App\Http\Controllers;

use App\Replication\Replication;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Painel de status do cliente (público, sem login, só leitura).
 * O cliente entra por um link secreto. Só mostra domínio, SSL e replicação:
 * nada de IP, incidentes, logs ou dados internos.
 */
class StatusPageController
{
    /** Dias antes do vencimento em que o painel já mostra "vence em breve". */
    private const WARN_DAYS = 30;

    public static function url(?string $token): ?string
    {
        return $token ? config('monitorly.public_url').'/status/'.$token : null;
    }

    // ---- Público

    public function show(string $token)
    {
        $client = preg_match('/^[A-Za-z0-9]{40}$/', $token)
            ? DB::selectOne('SELECT id, external_id, name FROM clients WHERE status_token=?', [$token])
            : null;
        abort_unless($client, 404, 'Link inválido ou desativado');
        DB::update('UPDATE clients SET status_viewed_at=now() WHERE id=?', [$client->id]);

        $stores = DB::select(<<<'SQL'
            SELECT id, external_id, name, url, ssl_valid_to, ssl_error, ssl_checked_at, domain_name, domain_expires_at, domain_checked_at
            FROM stores WHERE client_id=? AND active ORDER BY name
        SQL, [$client->id]);

        return response()->json([
            'client' => $client->name,
            'generatedAt' => now()->toIso8601String(),
            'stores' => array_map(fn ($s) => [
                'name' => $s->name,
                'site' => parse_url($s->url, PHP_URL_HOST) ?: $s->url,
                'domain' => [
                    'name' => $s->domain_name ?: self::registrable(parse_url($s->url, PHP_URL_HOST) ?: ''),
                    ...self::expiry($s->domain_expires_at, $s->domain_checked_at),
                ],
                'ssl' => self::ssl($s),
                'replication' => Replication::forStore($client->external_id, $s->external_id),
            ], $stores),
        ])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    // ---- Painel interno

    /** Gera um link novo (o antigo para de funcionar na hora). */
    public function generate(int $id)
    {
        $token = Str::random(40);
        $n = DB::update('UPDATE clients SET status_token=?, status_token_created_at=now() WHERE id=?', [$token, $id]);
        abort_unless($n, 404, 'Cliente não encontrado');
        Audit::log('gerou_link_painel_cliente', 'client', $id);

        return ['url' => self::url($token)];
    }

    public function disable(int $id)
    {
        $n = DB::update('UPDATE clients SET status_token=NULL, status_token_created_at=NULL WHERE id=?', [$id]);
        abort_unless($n, 404, 'Cliente não encontrado');
        Audit::log('desligou_link_painel_cliente', 'client', $id);

        return ['url' => null];
    }

    // ---- Ajudantes

    /** ok | expiring | expired | unknown, com a data e quantos dias faltam. */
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

    /** Mesmo formato de expiry(), mais "none" (loja sem HTTPS) e "invalid" (não confiável / de outro domínio). */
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

    /** "www.loja.com.br" -> "loja.com.br" (só para exibir quando a consulta do domínio ainda não rodou). */
    private static function registrable(string $host): string
    {
        return preg_replace('/^www\./i', '', $host);
    }
}
