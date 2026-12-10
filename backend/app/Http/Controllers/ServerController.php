<?php

namespace App\Http\Controllers;

use App\Servers\ServerWatch;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Servidores vigiados pelo agente (servidor principal do e-commerce). */
class ServerController
{
    private const LAST = '(SELECT row_to_json(r) FROM (SELECT received_at, rpm, unique_ips, s5xx, requests, login_posts, scans, load1, cpus, mem_used_pct, disk_used_pct, connections, syn_recv
        FROM server_reports WHERE server_id=sv.id ORDER BY received_at DESC LIMIT 1) r)';

    public function index()
    {
        $rows = DB::select('SELECT sv.id, sv.name, sv.active, sv.status, sv.status_reason, sv.hostname, sv.last_report_at, sv.agent_version, '.self::LAST.' AS last,
            (SELECT count(*)::int FROM server_findings f WHERE f.server_id=sv.id AND f.ended_at IS NULL) AS open_findings
            FROM servers sv ORDER BY sv.name');
        foreach ($rows as $r) {
            $r->last = $r->last ? json_decode($r->last) : null;
        }

        return $rows;
    }

    public function show(int $id)
    {
        $s = DB::selectOne('SELECT sv.id, sv.name, sv.active, sv.status, sv.status_reason, sv.hostname, sv.agent_version, sv.last_ip, sv.last_report_at, sv.created_at
            FROM servers sv WHERE id=?', [$id]) ?? abort(404, 'Servidor não encontrado');
        $last = DB::selectOne('SELECT * FROM server_reports WHERE server_id=? ORDER BY received_at DESC LIMIT 1', [$id]);
        if ($last) {
            foreach (['top_ips', 'login_top', 'scan_top', 'scan_examples', 'log_errors'] as $k) {
                $last->$k = json_decode($last->$k ?? '[]');
            }
        }
        $findings = DB::select('SELECT * FROM server_findings WHERE server_id=? ORDER BY ended_at IS NULL DESC, started_at DESC LIMIT 50', [$id]);
        foreach ($findings as $f) {
            $f->details = json_decode($f->details ?? 'null');
            $f->label = ServerWatch::KINDS[$f->kind] ?? $f->kind;
        }

        return [...(array) $s, 'last' => $last, 'findings' => $findings];
    }

    /** Gráfico: acessos por minuto, erros e carga nas últimas horas. */
    public function series(Request $request, int $id)
    {
        $hours = min(max((int) $request->query('hours', 24), 1), 24 * 30);
        $bucket = $hours <= 6 ? '1 minute' : ($hours <= 24 ? '5 minutes' : '1 hour');

        return DB::select("SELECT date_bin(?::interval, received_at, '2000-01-01') AS time, round(avg(rpm))::int AS rpm, max(rpm) AS max_rpm,
              round(avg(unique_ips))::int AS unique_ips, sum(s5xx)::int AS s5xx, sum(login_posts)::int AS login_posts, sum(scans)::int AS scans,
              round(avg(load1)::numeric, 2)::float AS load1, max(cpus) AS cpus
            FROM server_reports WHERE server_id=? AND received_at > now() - make_interval(hours => ?)
            GROUP BY 1 ORDER BY 1", [$bucket, $id, $hours]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|min:1|max:200']);
        $token = 'mon_'.Str::random(40);
        $id = DB::table('servers')->insertGetId(['name' => $data['name'], 'token_hash' => hash('sha256', $token)]);
        Audit::log('cadastrou_servidor', 'server', $id, $data);

        return response()->json(['id' => $id, 'token' => $token], 201);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate(['name' => 'sometimes|string|min:1|max:200', 'active' => 'sometimes|boolean']);
        abort_if(! $data, 400, 'Nada para alterar');
        abort_unless(DB::table('servers')->where('id', $id)->update($data), 404, 'Servidor não encontrado');
        Audit::log('configurou_servidor', 'server', $id, $data);

        return ['ok' => true];
    }

    /** Gera um token novo (o antigo para de funcionar na hora). */
    public function token(int $id)
    {
        $token = 'mon_'.Str::random(40);
        abort_unless(DB::table('servers')->where('id', $id)->update(['token_hash' => hash('sha256', $token)]), 404, 'Servidor não encontrado');
        Audit::log('trocou_token_servidor', 'server', $id);

        return ['token' => $token];
    }

    public function destroy(int $id)
    {
        $name = DB::table('servers')->where('id', $id)->value('name') ?? abort(404, 'Servidor não encontrado');
        DB::table('servers')->where('id', $id)->delete();
        Audit::log('excluiu_servidor', 'server', $id, ['name' => $name]);

        return ['ok' => true];
    }
}
