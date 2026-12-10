<?php

namespace App\Probes;

use App\Alerts\AlertQueue;
use App\Monitor\HttpResult;
use App\Monitor\Runner;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Teste de outros lugares (votação).
 *
 * Quando o servidor principal vê uma loja fora do ar e existem sondas funcionando,
 * a decisão não é tomada na hora: as sondas são chamadas para testar a mesma loja.
 * A loja só fica Offline se MAIS DA METADE dos locais (servidor principal + sondas)
 * também não conseguir acessar. Se a maioria acessou, o problema era do local que falhou
 * (ex.: internet do servidor) e a loja continua Online, sem alarme.
 *
 * Sem sondas (ou com todas sem sinal), funciona como antes: decide só com o servidor principal.
 */
class Consensus
{
    public const MAIN_NAME = 'Servidor principal';

    /** Sondas ligadas que deram sinal nos últimos minutos (as que podem votar). */
    public static function liveProbes(): array
    {
        return DB::select("SELECT id, name, city FROM probes WHERE active AND status <> 'silent'
            AND last_seen_at > now() - make_interval(mins => ?) ORDER BY id", [Settings::get('probeSilentMinutes')]);
    }

    public static function label(object $probe): string
    {
        return $probe->name.($probe->city ? " ({$probe->city})" : '');
    }

    /**
     * Chamado pelo Runner depois da verificação do servidor principal.
     * Devolve true quando a decisão ficou para depois (esperando as sondas).
     */
    public static function deferIfNeeded(object $store, array $c, HttpResult $r, int $attempts): bool
    {
        if ($c['status'] !== 'offline' || $c['errorType'] === 'blocked' || ! self::liveProbes()) {
            return false;
        }
        $payload = [
            'c' => $c, 'attempts' => $attempts,
            'r' => ['httpCode' => $r->httpCode, 'responseMs' => $r->responseMs, 'finalUrl' => $r->finalUrl, 'errorType' => $r->errorType, 'errorMessage' => $r->errorMessage],
        ];
        DB::update('UPDATE stores SET confirm_requested_at=now(), confirm_payload=?::jsonb WHERE id=?', [json_encode($payload), $store->id]);

        return true;
    }

    /**
     * Decide as lojas que estão esperando confirmação: quando todas as sondas vivas responderam
     * ou quando o tempo de espera acabou (decide com quem respondeu).
     *
     * @param  int[]|null  $storeIds  só essas lojas (null = todas pendentes)
     * @return int quantas lojas foram decididas
     */
    public static function resolvePending(?array $storeIds = null): int
    {
        $sql = 'SELECT id, confirm_requested_at, EXTRACT(EPOCH FROM now() - confirm_requested_at) AS waited FROM stores WHERE confirm_requested_at IS NOT NULL';
        $params = [];
        if ($storeIds !== null) {
            if (! $storeIds) {
                return 0;
            }
            $sql .= ' AND id IN ('.implode(',', array_fill(0, count($storeIds), '?')).')';
            $params = array_values($storeIds);
        }
        $pending = DB::select($sql, $params);
        if (! $pending) {
            return 0;
        }
        $live = collect(self::liveProbes())->keyBy('id');
        $wait = Settings::get('probeConfirmSeconds');
        $done = 0;

        foreach ($pending as $p) {
            $answers = DB::select('SELECT DISTINCT ON (pc.probe_id) pc.*, pr.name, pr.city FROM probe_checks pc JOIN probes pr ON pr.id = pc.probe_id
                WHERE pc.store_id=? AND pc.checked_at >= ? AND pr.active ORDER BY pc.probe_id, pc.checked_at DESC', [$p->id, $p->confirm_requested_at]);
            $missing = $live->keys()->diff(collect($answers)->pluck('probe_id'));
            if ($missing->isNotEmpty() && (float) $p->waited < $wait) {
                continue; // ainda esperando alguma sonda
            }
            // "pega" a loja (evita decidir duas vezes se dois processos chegarem juntos)
            $payload = DB::transaction(function () use ($p) {
                $row = DB::selectOne('SELECT confirm_payload FROM stores WHERE id=? AND confirm_requested_at=? FOR UPDATE', [$p->id, $p->confirm_requested_at]);
                if ($row) {
                    DB::update('UPDATE stores SET confirm_requested_at=NULL, confirm_payload=NULL WHERE id=?', [$p->id]);
                }

                return $row ? json_decode($row->confirm_payload, true) : null;
            });
            if (! $payload) {
                continue;
            }
            self::decide($p->id, $payload, $answers);
            $done++;
        }

        return $done;
    }

    /** Conta os votos e grava o resultado final (incidente, alerta etc. pelo Runner de sempre). */
    private static function decide(int $storeId, array $payload, array $answers): void
    {
        $store = DB::selectOne('SELECT s.*, c.name AS client_name FROM stores s JOIN clients c ON c.id = s.client_id WHERE s.id = ?', [$storeId]);
        if (! $store) {
            return;
        }
        $c = $payload['c'];
        $pr = $payload['r'];

        $votes = [['name' => self::MAIN_NAME, 'status' => 'offline', 'http_code' => $pr['httpCode'], 'response_ms' => $pr['responseMs'], 'error' => $c['reason']]];
        foreach ($answers as $a) {
            $votes[] = ['name' => self::label($a), 'probe_id' => $a->probe_id, 'status' => $a->status, 'http_code' => $a->http_code,
                'response_ms' => $a->response_ms, 'error' => $a->error_message];
        }
        $total = count($votes);
        $down = count(array_filter($votes, fn ($v) => $v['status'] === 'offline'));
        $failedNames = implode(', ', array_column(array_filter($votes, fn ($v) => $v['status'] === 'offline'), 'name'));
        $summary = ['offline' => $down, 'total' => $total, 'locations' => $votes];

        if ($down * 2 > $total) {
            // maioria não conseguiu acessar: a loja caiu mesmo
            if ($total > 1) {
                $c['reason'] .= " · confirmado por $down de $total locais";
            }
            $r = new HttpResult(false, $pr['httpCode'], $pr['responseMs'], $pr['finalUrl'] ?? $store->url, [], $pr['errorType'], $pr['errorMessage']);
            (new Runner)->saveResult($store, $c, $r, (int) $payload['attempts'], $summary);

            return;
        }

        // a maioria acessou: o problema era de quem falhou (ex.: internet do servidor principal)
        $ok = collect($answers)->filter(fn ($a) => $a->status !== 'offline')->sortBy('response_ms')->first();
        $c = ['status' => 'online', 'errorType' => null,
            'reason' => "Funcionando. Só não acessou de: $failedNames (".($total - $down)." de $total locais acessaram normal)"];
        $r = new HttpResult(true, $ok->http_code, $ok->response_ms, $store->url);
        (new Runner)->saveResult($store, $c, $r, (int) $payload['attempts'], $summary, true);

        $label = "{$store->name} ({$store->client_name})";
        DB::table('events')->insert(['store_id' => $store->id, 'client_id' => $store->client_id, 'type' => 'location_disagree', 'level' => 'info',
            'message' => "$label: o servidor principal não conseguiu acessar, mas ".($total - $down)." de $total locais acessaram normal. Sem alarme."]);
        self::checkMainInternet();
    }

    /** Muitas lojas falhando só do servidor principal = problema na internet do servidor, não nas lojas. */
    public static function checkMainInternet(): void
    {
        $n = DB::selectOne("SELECT count(DISTINCT store_id)::int AS n FROM checks WHERE main_overruled AND checked_at > now() - interval '10 minutes'")->n;
        if ($n >= 3) {
            AlertQueue::push('probe_problem', '🌐 Servidor principal com problema para acessar a internet',
                "Nos últimos 10 minutos o servidor principal do Monitorly não conseguiu acessar $n lojas, mas as sondas de outros lugares acessaram normal.\n"
                .'As lojas NÃO foram marcadas como offline. Vale olhar a internet/DNS/firewall do servidor do Monitorly.',
                'warning', 'main_internet', null, null, 60);
        }
    }

    /** Roda a cada minuto: marca sondas sem sinal (saem da votação) e avisa a equipe. */
    public static function checkSilent(): void
    {
        $minutes = Settings::get('probeSilentMinutes');
        $silent = DB::select("UPDATE probes SET status='silent' WHERE active AND status <> 'silent' AND last_seen_at IS NOT NULL
            AND last_seen_at < now() - make_interval(mins => ?) RETURNING *", [$minutes]);
        foreach ($silent as $p) {
            $name = self::label($p);
            DB::table('events')->insert(['type' => 'probe_silent', 'level' => 'warning', 'message' => "Sonda $name sem sinal há $minutes minutos (saiu da votação)"]);
            AlertQueue::push('probe_problem', "📡 Sonda $name sem sinal",
                "A sonda $name parou de dar sinal há $minutes minutos.\nEnquanto ela estiver fora, as lojas são decididas pelos outros locais.\n"
                .'Confira se a máquina está ligada, com internet e se o cron da sonda está rodando.',
                'warning', "probe_silent:{$p->id}", null, null, 60);
        }
    }

    /** Sonda voltou a dar sinal. */
    public static function probeBack(object $probe): void
    {
        $name = self::label($probe);
        DB::table('events')->insert(['type' => 'probe_back', 'level' => 'success', 'message' => "Sonda $name voltou a dar sinal"]);
        AlertQueue::push('probe_problem', "✅ Sonda $name voltou", "A sonda $name voltou a dar sinal e entrou de novo na votação.",
            'success', "probe_back:{$probe->id}", null, null, 30);
    }

    /** Status de uma resposta da sonda, com as mesmas regras do servidor principal. */
    public static function probeStatus(array $res, object $store): string
    {
        if (! empty($res['error_type']) || ! isset($res['http_code']) || $res['http_code'] >= 500) {
            return 'offline';
        }
        if ($res['http_code'] >= 400 || ($res['response_ms'] ?? 0) > $store->slow_threshold_ms) {
            return 'unstable';
        }

        return 'online';
    }
}
