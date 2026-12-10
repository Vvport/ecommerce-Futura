<?php

namespace App\Http\Controllers;

use App\Jobs\RunPageSpeed;
use App\Monitor\DomainChecker;
use App\Monitor\Ssrf;
use App\PageSpeed\PageSpeed;
use App\PageSpeed\PageSpeedClient;
use App\Support\Audit;
use App\Support\Fmt;
use App\Support\Settings;
use App\Support\Stats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreController
{
    private const UPTIME_24H = "(SELECT round(100.0 * count(*) FILTER (WHERE k.status <> 'offline') / NULLIF(count(*),0), 2)::float FROM checks k WHERE k.store_id=s.id AND k.checked_at > now() - interval '24 hours')";

    public function index(Request $request)
    {
        $status = $request->query('status') ?: null;
        $clientId = $request->query('clientId') ? (int) $request->query('clientId') : null;
        $q = $request->filled('q') ? '%'.$request->query('q').'%' : null;

        return DB::select('
            SELECT s.id, s.name, s.url, s.status, s.status_reason, s.active, s.interval_minutes, s.last_check_at, s.last_response_ms,
              s.last_http_code, s.ssl_valid_to, s.domain_expires_at, s.source, c.id AS client_id, c.name AS client_name,
              '.self::UPTIME_24H.' AS uptime_24h,
              (SELECT p.score FROM pagespeed_results p WHERE p.store_id=s.id AND p.strategy=\'mobile\' AND p.error IS NULL ORDER BY p.checked_at DESC LIMIT 1) AS pagespeed_mobile
            FROM stores s JOIN clients c ON c.id=s.client_id
            WHERE (?::text IS NULL OR s.status=?) AND (?::int IS NULL OR c.id=?)
              AND (?::text IS NULL OR s.name ILIKE ? OR s.url ILIKE ? OR c.name ILIKE ?)
            ORDER BY CASE s.status WHEN \'offline\' THEN 0 WHEN \'unstable\' THEN 1 WHEN \'unknown\' THEN 2 ELSE 3 END, c.name, s.name
        ', [$status, $status, $clientId, $clientId, $q, $q, $q, $q]);
    }

    public function show(int $id)
    {
        $s = DB::selectOne('SELECT s.*, c.name AS client_name, c.external_id AS client_external_id, '.self::UPTIME_24H.' AS uptime_24h
            FROM stores s JOIN clients c ON c.id=s.client_id WHERE s.id=?', [$id]) ?? abort(404, 'Loja não encontrada');

        return [...(array) $s, 'incidents' => DB::select('SELECT * FROM incidents WHERE store_id=? ORDER BY started_at DESC LIMIT 20', [$id])];
    }

    public function checks(Request $request, int $id)
    {
        $limit = min((int) $request->query('limit', 50) ?: 50, 500);
        $problems = $request->query('problems') === '1' ? "AND status <> 'online'" : '';

        return DB::select("SELECT * FROM checks WHERE store_id=? $problems ORDER BY checked_at DESC LIMIT ?", [$id, $limit]);
    }

    public function series(Request $request, int $id)
    {
        $r = Fmt::range($request->query('range'));

        return Stats::series($r['hours'], $r['key'] === '24h' ? '30 minutes' : $r['bucket'], $id);
    }

    public function timeline(Request $request, int $id)
    {
        return Stats::timeline($id, Fmt::range($request->query('range'))['hours']);
    }

    /** Verificação do domínio em tempo real (DNS + data de expiração no registro). */
    public function domain(int $id, DomainChecker $checker)
    {
        $url = DB::table('stores')->where('id', $id)->value('url') ?? abort(404, 'Loja não encontrada');
        $d = $checker->check(parse_url($url, PHP_URL_HOST), Settings::get('domainWarningDays'));
        DB::update('UPDATE stores SET domain_name=?, domain_expires_at=COALESCE(?, domain_expires_at), domain_registrar=COALESCE(?, domain_registrar), domain_status=?, domain_checked_at=now() WHERE id=?',
            [$d['domain'], $d['expires_at'], $d['registrar'], $d['status'], $id]);

        return [...$d, 'checked_at' => now()->toIso8601String()];
    }

    /** Nota de velocidade: última análise (celular e computador) e histórico das notas. */
    public function pagespeed(Request $request, int $id)
    {
        abort_unless(DB::table('stores')->where('id', $id)->exists(), 404, 'Loja não encontrada');
        $days = min(max((int) $request->query('days', 90), 7), 365);

        return [
            'configured' => PageSpeedClient::configured(),
            'latest' => PageSpeed::latest($id),
            'history' => DB::select('SELECT strategy, checked_at, score FROM pagespeed_results
                WHERE store_id=? AND score IS NOT NULL AND checked_at > now() - make_interval(days => ?) ORDER BY checked_at', [$id, $days]),
        ];
    }

    /** Pede uma análise de velocidade agora (celular e computador). */
    public function pagespeedRun(int $id)
    {
        abort_unless(DB::table('stores')->where('id', $id)->exists(), 404, 'Loja não encontrada');
        abort_unless(PageSpeedClient::configured(), 400, 'Análise de velocidade desligada: falta a chave PAGESPEED_API_KEY no .env do servidor.');
        $recent = DB::table('pagespeed_results')->where('store_id', $id)->where('checked_at', '>', now()->subMinutes(2))->exists();
        abort_if($recent, 429, 'Esta loja acabou de ser analisada. Espere 2 minutos.');
        RunPageSpeed::dispatch($id, 'mobile');
        RunPageSpeed::dispatch($id, 'desktop');
        Audit::log('pediu_analise_velocidade', 'store', $id);

        return ['ok' => true];
    }

    /** Pede ao worker para verificar agora. */
    public function checkNow(int $id)
    {
        DB::update('UPDATE stores SET next_check_at=now(), ssl_checked_at=NULL WHERE id=?', [$id]);

        return ['ok' => true];
    }

    private const CONFIG_RULES = [
        'name' => 'sometimes|string|min:1|max:200',
        'active' => 'sometimes|boolean',
        'interval_minutes' => 'sometimes|integer|in:1,3,5,10',
        'timeout_ms' => 'sometimes|integer|min:2000|max:60000',
        'slow_threshold_ms' => 'sometimes|integer|min:200|max:60000',
    ];

    public function update(Request $request, int $id)
    {
        $data = $request->validate(self::CONFIG_RULES);
        abort_if(! $data, 400, 'Nada para alterar');
        $n = DB::table('stores')->where('id', $id)->update([...$data, 'next_check_at' => now()]);
        abort_if(! $n, 404, 'Loja não encontrada');
        Audit::log('configurou_loja', 'store', $id, $data);

        return DB::selectOne('SELECT * FROM stores WHERE id=?', [$id]);
    }

    /** Cadastro manual (para lojas que ainda não estão no sistema interno). */
    public function store(Request $request)
    {
        $data = $request->validate([
            ...self::CONFIG_RULES,
            'client_id' => 'required|integer|exists:clients,id',
            'name' => 'required|string|max:200',
            'url' => 'required|string|max:2000',
        ]);
        try {
            Ssrf::validateUrl($data['url']);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }
        $id = DB::table('stores')->insertGetId([
            'client_id' => $data['client_id'], 'source' => 'manual', 'name' => $data['name'], 'url' => $data['url'],
            'interval_minutes' => $data['interval_minutes'] ?? 5, 'timeout_ms' => $data['timeout_ms'] ?? 15000,
            'slow_threshold_ms' => $data['slow_threshold_ms'] ?? 3000,
        ]);
        Audit::log('cadastrou_loja', 'store', $id, $data);

        return response()->json(DB::selectOne('SELECT * FROM stores WHERE id=?', [$id]), 201);
    }

    public function destroy(int $id)
    {
        $s = DB::selectOne('SELECT source, name FROM stores WHERE id=?', [$id]) ?? abort(404, 'Loja não encontrada');
        abort_if($s->source !== 'manual', 400, 'Lojas sincronizadas do sistema interno não podem ser excluídas aqui. Desative o monitoramento.');
        DB::delete('DELETE FROM stores WHERE id=?', [$id]);
        Audit::log('excluiu_loja', 'store', $id, ['name' => $s->name]);

        return ['ok' => true];
    }
}
