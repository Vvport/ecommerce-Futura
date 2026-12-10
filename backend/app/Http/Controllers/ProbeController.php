<?php

namespace App\Http\Controllers;

use App\Probes\Consensus;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Teste de outros lugares.
 * - Painel: cadastrar sondas, ver como estão e ver o resultado por local de cada loja.
 * - Sonda (sem login, com token): pede tarefas e manda resultados.
 */
class ProbeController
{
    // ---------------------------------------------------------------- painel

    public function index()
    {
        return DB::select("SELECT p.id, p.name, p.city, p.active, p.status, p.version, p.last_ip, p.last_seen_at, p.created_at,
              (SELECT count(*)::int FROM probe_checks pc WHERE pc.probe_id=p.id AND pc.checked_at > now() - interval '1 hour') AS checks_1h,
              (SELECT count(*)::int FROM probe_checks pc WHERE pc.probe_id=p.id AND pc.checked_at > now() - interval '1 hour' AND pc.status='offline') AS offline_1h,
              (SELECT count(*)::int FROM probe_checks pc WHERE pc.probe_id=p.id AND pc.purpose='confirm' AND pc.checked_at > now() - interval '24 hours') AS confirms_24h
            FROM probes p ORDER BY p.name");
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|min:1|max:100', 'city' => 'nullable|string|max:100']);
        $token = 'prb_'.Str::random(40);
        $id = DB::table('probes')->insertGetId([...$data, 'token_hash' => hash('sha256', $token)]);
        Audit::log('cadastrou_sonda', 'probe', $id, $data);

        return response()->json(['id' => $id, 'token' => $token], 201);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate(['name' => 'sometimes|string|min:1|max:100', 'city' => 'sometimes|nullable|string|max:100', 'active' => 'sometimes|boolean']);
        abort_if(! $data, 400, 'Nada para alterar');
        abort_unless(DB::table('probes')->where('id', $id)->update($data), 404, 'Sonda não encontrada');
        Audit::log('configurou_sonda', 'probe', $id, $data);

        return ['ok' => true];
    }

    public function token(int $id)
    {
        $token = 'prb_'.Str::random(40);
        abort_unless(DB::table('probes')->where('id', $id)->update(['token_hash' => hash('sha256', $token)]), 404, 'Sonda não encontrada');
        Audit::log('trocou_token_sonda', 'probe', $id);

        return ['token' => $token];
    }

    public function destroy(int $id)
    {
        $name = DB::table('probes')->where('id', $id)->value('name') ?? abort(404, 'Sonda não encontrada');
        DB::table('probes')->where('id', $id)->delete();
        Audit::log('excluiu_sonda', 'probe', $id, ['name' => $name]);

        return ['ok' => true];
    }

    /** Página da loja: como a loja está vista de cada local. */
    public function storeLocations(int $id)
    {
        $store = DB::selectOne('SELECT id, confirm_requested_at FROM stores WHERE id=?', [$id]) ?? abort(404, 'Loja não encontrada');
        $last = DB::selectOne('SELECT checked_at, status, http_code, response_ms, error_message, votes, main_overruled FROM checks WHERE store_id=? ORDER BY checked_at DESC LIMIT 1', [$id]);

        $main = ['name' => Consensus::MAIN_NAME, 'main' => true, 'status' => null, 'http_code' => null, 'response_ms' => null, 'error' => null, 'checked_at' => null];
        $lastVote = null;
        if ($last) {
            $votes = $last->votes ? json_decode($last->votes, true) : null;
            $mv = $votes['locations'][0] ?? null; // como o servidor principal viu (antes da votação)
            $main = [...$main, 'status' => $mv['status'] ?? $last->status, 'http_code' => $mv['http_code'] ?? $last->http_code,
                'response_ms' => $mv['response_ms'] ?? $last->response_ms, 'error' => $mv ? $mv['error'] : ($last->status === 'online' ? null : $last->error_message),
                'checked_at' => $last->checked_at];
            if ($votes) {
                $lastVote = ['checked_at' => $last->checked_at, 'offline' => $votes['offline'], 'total' => $votes['total'], 'final' => $last->status,
                    'main_overruled' => (bool) $last->main_overruled, 'locations' => $votes['locations']];
            }
        }
        $probes = DB::select('SELECT p.id, p.name, p.city, p.status AS probe_status, pc.status, pc.http_code, pc.response_ms, pc.error_message AS error, pc.checked_at, pc.purpose
            FROM probes p LEFT JOIN LATERAL (SELECT * FROM probe_checks WHERE probe_id=p.id AND store_id=? ORDER BY checked_at DESC LIMIT 1) pc ON true
            WHERE p.active ORDER BY p.name', [$id]);
        $locations = [$main];
        foreach ($probes as $p) {
            $locations[] = ['name' => Consensus::label($p), 'main' => false, 'probe_id' => $p->id, 'probe_status' => $p->probe_status, 'status' => $p->status,
                'http_code' => $p->http_code, 'response_ms' => $p->response_ms, 'error' => $p->error, 'checked_at' => $p->checked_at];
        }
        $lastVote ??= ($v = DB::selectOne('SELECT checked_at, status, votes, main_overruled FROM checks WHERE store_id=? AND votes IS NOT NULL ORDER BY checked_at DESC LIMIT 1', [$id]))
            ? ['checked_at' => $v->checked_at, 'final' => $v->status, 'main_overruled' => (bool) $v->main_overruled, ...array_intersect_key(json_decode($v->votes, true), array_flip(['offline', 'total', 'locations']))]
            : null;

        return [
            'enabled' => count($probes) > 0,
            'live' => count(Consensus::liveProbes()),
            'waiting' => $store->confirm_requested_at !== null,
            'locations' => $locations,
            'last_vote' => $lastVote,
        ];
    }

    // ---------------------------------------------------------------- sonda

    private function probe(Request $request): object
    {
        $token = (string) $request->bearerToken();
        $probe = $token !== '' ? DB::selectOne('SELECT * FROM probes WHERE token_hash=?', [hash('sha256', $token)]) : null;
        abort_unless($probe, 401, 'Token da sonda inválido');
        abort_unless($probe->active, 403, 'Sonda desativada no Monitorly');

        return $probe;
    }

    /** A sonda pede o que testar. Primeiro as confirmações (urgentes), depois a rotina. */
    public function tasks(Request $request)
    {
        $probe = $this->probe($request);
        $version = substr((string) $request->header('X-Probe-Version', ''), 0, 20) ?: null;
        DB::update("UPDATE probes SET last_seen_at=now(), last_ip=?, version=?, status='ok' WHERE id=?", [$request->ip(), $version, $probe->id]);
        if ($probe->status === 'silent') {
            Consensus::probeBack($probe);
        }

        $confirm = DB::select('SELECT s.id, s.url, s.timeout_ms FROM stores s
            WHERE s.confirm_requested_at IS NOT NULL
              AND NOT EXISTS (SELECT 1 FROM probe_checks pc WHERE pc.probe_id=? AND pc.store_id=s.id AND pc.checked_at >= s.confirm_requested_at)
            ORDER BY s.confirm_requested_at LIMIT 100', [$probe->id]);
        $limit = min(max((int) $request->query('max', 50), 1), 200);
        $routine = DB::select('SELECT s.id, s.url, s.timeout_ms FROM stores s
            WHERE s.active AND s.confirm_requested_at IS NULL
              AND NOT EXISTS (SELECT 1 FROM probe_checks pc WHERE pc.probe_id=? AND pc.store_id=s.id AND pc.checked_at > now() - make_interval(mins => ?))
            ORDER BY s.id LIMIT ?', [$probe->id, Settings::get('probeRoutineMinutes'), $limit]);

        return ['confirm' => $confirm, 'routine' => $routine, 'poll_seconds' => 10];
    }

    /** A sonda manda o resultado dos testes. */
    public function results(Request $request)
    {
        $probe = $this->probe($request);
        $data = $request->validate([
            'results' => 'present|array|max:300',
            'results.*.store_id' => 'required|integer',
            'results.*.purpose' => 'required|in:routine,confirm',
            'results.*.http_code' => 'nullable|integer|min:100|max:599',
            'results.*.response_ms' => 'nullable|integer|min:0|max:600000',
            'results.*.error_type' => 'nullable|string|in:timeout,dns,connection,ssl,blocked,unknown',
            'results.*.error_message' => 'nullable|string|max:500',
        ]);
        DB::update("UPDATE probes SET last_seen_at=now(), status='ok' WHERE id=?", [$probe->id]);

        $ids = array_unique(array_column($data['results'], 'store_id'));
        $stores = $ids ? collect(DB::table('stores')->whereIn('id', $ids)->get(['id', 'slow_threshold_ms']))->keyBy('id') : collect();
        $rows = [];
        $confirmed = [];
        foreach ($data['results'] as $res) {
            $store = $stores->get($res['store_id']);
            if (! $store) {
                continue; // loja apagada nesse meio tempo
            }
            $rows[] = ['probe_id' => $probe->id, 'store_id' => $store->id, 'purpose' => $res['purpose'], 'status' => Consensus::probeStatus($res, $store),
                'http_code' => $res['http_code'] ?? null, 'response_ms' => $res['response_ms'] ?? null,
                'error_type' => $res['error_type'] ?? null, 'error_message' => isset($res['error_message']) ? mb_substr($res['error_message'], 0, 500) : null];
            if ($res['purpose'] === 'confirm') {
                $confirmed[] = $store->id;
            }
        }
        if ($rows) {
            DB::table('probe_checks')->insert($rows);
        }
        // se todas as sondas já responderam, decide agora (sem esperar o agendador)
        $decided = Consensus::resolvePending(array_values(array_unique($confirmed)));

        return ['ok' => true, 'saved' => count($rows), 'decided' => $decided];
    }

    /** Baixa o script da sonda (para instalar com curl). */
    public function script()
    {
        return response()->file(resource_path('probe/monitorly-probe.php'), ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
