<?php

namespace App\Monitor;

use App\Alerts\AlertQueue;
use App\Probes\Consensus;
use App\Support\Fmt;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Executa a verificação de uma loja e cuida de status, incidentes, atividades e alertas. */
class Runner
{
    private const STATUS_PT = ['online' => 'Online', 'unstable' => 'Instável', 'offline' => 'Offline', 'unknown' => 'Desconhecido'];

    public function __construct(
        private HttpChecker $http = new HttpChecker,
        private SslChecker $ssl = new SslChecker,
        private DomainChecker $domain = new DomainChecker,
        private ContentWatch $content = new ContentWatch,
    ) {
    }

    /** Verifica a loja, com novas tentativas antes de confirmar falha (evita falso positivo). */
    public function runCheck(object $store): array
    {
        $retries = Settings::get('retries');
        $delay = Settings::get('retryDelaySeconds');
        $attempts = [];
        for ($i = 0; $i <= $retries; $i++) {
            $r = $this->http->check($store->url, $store->timeout_ms);
            $attempts[] = $r;
            if (! $r->isFailure() || $r->errorType === 'blocked') {
                break;
            }
            if ($i < $retries) {
                sleep($delay);
            }
        }
        $last = end($attempts);
        $c = Classifier::classify($attempts, $store->url, $store->slow_threshold_ms);
        // Servidor principal viu a loja fora do ar e existem sondas: pergunta aos outros locais antes de decidir
        if (Consensus::deferIfNeeded($store, $c, $last, count($attempts))) {
            return ['classification' => $c, 'result' => $last, 'attempts' => count($attempts), 'deferred' => true];
        }
        $this->saveResult($store, $c, $last, count($attempts));
        try {
            $this->content->inspect($store, $last);
        } catch (\Throwable $e) {
            Log::warning('falha ao comparar a página', ['store' => $store->id, 'error' => $e->getMessage()]);
        }

        return ['classification' => $c, 'result' => $last, 'attempts' => count($attempts)];
    }

    private function event(object $store, string $type, string $level, string $message): void
    {
        DB::table('events')->insert(['store_id' => $store->id, 'client_id' => $store->client_id, 'type' => $type, 'level' => $level, 'message' => $message]);
    }

    private function update(int $incidentId, string $message): void
    {
        DB::table('incident_updates')->insert(['incident_id' => $incidentId, 'kind' => 'system', 'message' => $message]);
    }

    /**
     * @param  array|null  $votes  resultado da votação entre locais (servidor principal + sondas), quando houve
     * @param  bool  $mainOverruled  o servidor principal não acessou, mas a maioria dos locais acessou
     */
    public function saveResult(object $store, array $c, HttpResult $r, int $attempts, ?array $votes = null, bool $mainOverruled = false): void
    {
        $clientName = $store->client_name ?? DB::table('clients')->where('id', $store->client_id)->value('name');
        $label = "{$store->name} ({$clientName})";
        $prev = DB::table('stores')->where('id', $store->id)->value('status') ?? $store->status;

        DB::table('checks')->insert([
            'store_id' => $store->id, 'status' => $c['status'], 'http_code' => $r->httpCode, 'response_ms' => $r->responseMs,
            'error_type' => $c['errorType'], 'error_message' => $c['status'] === 'online' && ! $mainOverruled ? null : $c['reason'],
            'final_url' => $r->finalUrl, 'attempts' => $attempts,
            'votes' => $votes ? json_encode($votes) : null, 'main_overruled' => $mainOverruled,
        ]);
        DB::update(<<<'SQL'
            UPDATE stores SET status_changed_at = CASE WHEN status <> ? THEN now() ELSE status_changed_at END,
              status=?, status_reason=?, last_check_at=now(), last_response_ms=?, last_http_code=?
            WHERE id=?
        SQL, [$c['status'], $c['status'], $c['reason'], $r->responseMs, $r->httpCode, $store->id]);

        $open = DB::selectOne('SELECT * FROM incidents WHERE store_id=? AND recovered_at IS NULL', [$store->id]);

        // ---- Voltou ao normal
        if ($c['status'] === 'online') {
            if ($open) {
                $inc = DB::transaction(function () use ($open) {
                    $inc = DB::selectOne(<<<'SQL'
                        UPDATE incidents SET recovered_at=now(), last_seen_at=now(),
                          duration_seconds = EXTRACT(EPOCH FROM now() - started_at)::int,
                          resolved_at = CASE WHEN status = 'aberto' THEN now() ELSE resolved_at END,
                          status = CASE WHEN status = 'aberto' THEN 'resolvido' ELSE status END
                        WHERE id=? RETURNING *
                    SQL, [$open->id]);
                    $this->update($open->id, 'Loja voltou a funcionar. Duração total: '.Fmt::duration($inc->duration_seconds).'.');

                    return $inc;
                });
                $dur = Fmt::duration($inc->duration_seconds);
                $this->event($store, 'recovered', 'success', "$label voltou a funcionar após $dur");
                if ($open->severity === 'critical' || $prev === 'offline') {
                    AlertQueue::push('recovered', "✅ {$store->name} voltou a funcionar",
                        "$label está online novamente.\nURL: {$store->url}\nFicou fora por $dur.\nTempo de resposta: {$r->responseMs} ms",
                        'success', "recovered:{$open->id}", $store->id, $open->id, 100000);
                }
            } elseif ($prev !== 'online' && $prev !== 'unknown') {
                $this->event($store, 'recovered', 'success', "$label voltou ao normal");
            }

            return;
        }

        // ---- Problema (instável ou offline)
        $errLabel = Classifier::LABELS[$c['errorType'] ?? 'unknown'] ?? 'Falha';
        $severity = $c['status'] === 'offline' ? 'critical' : 'warning';
        $isNew = false;
        $escalated = false;

        if (! $open) {
            $incidentId = DB::transaction(function () use ($store, $c, $r, $severity, $errLabel) {
                $id = DB::table('incidents')->insertGetId([
                    'store_id' => $store->id, 'client_id' => $store->client_id, 'type' => $c['errorType'] ?? 'unknown',
                    'severity' => $severity, 'title' => "$errLabel em {$store->name}", 'http_code' => $r->httpCode, 'response_ms' => $r->responseMs,
                ]);
                $this->update($id, "Incidente aberto automaticamente: {$c['reason']}");

                return $id;
            });
            $isNew = true;
        } else {
            $incidentId = $open->id;
            $escalated = $open->severity === 'warning' && $severity === 'critical';
            $set = ['last_seen_at' => now(), 'failure_count' => DB::raw('failure_count + 1')];
            if ($r->httpCode !== null) {
                $set['http_code'] = $r->httpCode;
            }
            if ($r->responseMs !== null) {
                $set['response_ms'] = $r->responseMs;
            }
            if ($escalated) {
                $set += ['severity' => 'critical', 'type' => $c['errorType'], 'title' => "$errLabel em {$store->name}"];
            }
            DB::table('incidents')->where('id', $open->id)->update($set);
            if ($escalated || $prev !== $c['status']) {
                $this->update($open->id, 'Status mudou de '.(self::STATUS_PT[$prev] ?? $prev).' para '.self::STATUS_PT[$c['status']].": {$c['reason']}");
            }
        }

        if ($prev !== $c['status']) {
            $this->event($store, $c['errorType'] ?? $c['status'], $severity, "$label: {$c['reason']}");
        }

        if ($c['status'] === 'offline' && ($isNew || $escalated || $prev !== 'offline')) {
            AlertQueue::push('offline', "🔴 {$store->name} está OFFLINE",
                "$label ficou indisponível.\nURL: {$store->url}\nMotivo: {$c['reason']}".($r->httpCode ? "\nCódigo HTTP: {$r->httpCode}" : ''),
                'critical', "offline:$incidentId", $store->id, $incidentId, 100000);
            AlertQueue::push('critical_incident', "🚨 Incidente crítico #$incidentId: {$store->name}",
                "Incidente crítico aberto para $label.\n{$c['reason']}", 'critical', "critical:$incidentId", $store->id, $incidentId, 100000);
        }
        if ($c['errorType'] === 'slow') {
            AlertQueue::push('slow', "🟡 Lentidão em {$store->name}", "$label está lenta.\n{$c['reason']}\nURL: {$store->url}",
                'warning', "slow:{$store->id}", $store->id, $incidentId);
        }

        // Falhas recorrentes: muitos incidentes na mesma loja em 24h
        if ($isNew) {
            $n = DB::selectOne("SELECT count(*)::int AS n FROM incidents WHERE store_id=? AND started_at > now() - interval '24 hours'", [$store->id])->n;
            if ($n >= Settings::get('recurringThreshold')) {
                $this->event($store, 'recurring', 'warning', "$label: $n incidentes nas últimas 24h");
                AlertQueue::push('recurring_failures', "🔁 Falhas recorrentes em {$store->name}",
                    "$label teve $n incidentes nas últimas 24 horas. Vale investigar a causa.", 'warning', "recurring:{$store->id}", $store->id, null, 24 * 60);
            }
        }
    }

    /** Verifica certificado SSL e domínio. Roda com menos frequência que o check HTTP. */
    public function runSslAndDomain(object $store, bool $forceDomain = false): ?array
    {
        $u = parse_url($store->url);
        $host = $u['host'];
        $label = $store->name.(isset($store->client_name) ? " ({$store->client_name})" : '');

        if (($u['scheme'] ?? '') === 'https') {
            $ssl = $this->ssl->check($host, $u['port'] ?? 443);
            DB::table('stores')->where('id', $store->id)->update([
                'ssl_valid_from' => $ssl['valid_from'], 'ssl_valid_to' => $ssl['valid_to'], 'ssl_issuer' => $ssl['issuer'],
                'ssl_subject' => $ssl['subject'], 'ssl_error' => $ssl['error'], 'ssl_checked_at' => now(),
            ]);
            if ($ssl['valid_to']) {
                $days = (int) floor((strtotime($ssl['valid_to']) - time()) / 86400);
                if ($days <= Settings::get('sslWarningDays')) {
                    $msg = $days < 0 ? "Certificado SSL de $label VENCEU há ".(-$days).' dia(s)' : "Certificado SSL de $label vence em $days dia(s)";
                    // só registra no histórico da loja (1x por dia). O aviso para a equipe sai
                    // num PDF único com todas as lojas (monitorly:expiry-report), sem um alerta por loja.
                    $recent = DB::selectOne("SELECT 1 FROM events WHERE store_id=? AND type='ssl_expiring' AND created_at > now() - interval '24 hours'", [$store->id]);
                    if (! $recent) {
                        $this->event($store, 'ssl_expiring', 'warning', $msg);
                    }
                }
            }
        } else {
            DB::table('stores')->where('id', $store->id)->update(['ssl_error' => 'Loja sem HTTPS', 'ssl_checked_at' => now()]);
        }

        $stale = empty($store->domain_checked_at) || strtotime($store->domain_checked_at) < time() - 12 * 3600;
        if (! $forceDomain && ! $stale) {
            return null;
        }
        $d = $this->domain->check($host, Settings::get('domainWarningDays'));
        DB::table('stores')->where('id', $store->id)->update([
            'domain_name' => $d['domain'], 'domain_expires_at' => $d['expires_at'], 'domain_registrar' => $d['registrar'],
            'domain_status' => $d['status'], 'domain_checked_at' => now(),
        ]);
        if (in_array($d['status'], ['unresolved', 'expired', 'expiring'], true)) {
            $name = $d['domain'] ?? $host;
            $msg = match ($d['status']) {
                'unresolved' => "Falha na verificação do domínio $name (não resolve)",
                'expired' => "Domínio $name está vencido",
                default => "Domínio $name vence em ".(int) floor((strtotime($d['expires_at']) - time()) / 86400).' dia(s)',
            };
            $recent = DB::selectOne("SELECT 1 FROM events WHERE store_id=? AND type='domain' AND created_at > now() - interval '24 hours'", [$store->id]);
            if (! $recent) {
                $this->event($store, 'domain', 'warning', "$label: $msg");
            }
        }

        return $d;
    }
}
