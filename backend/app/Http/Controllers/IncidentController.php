<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IncidentController
{
    public const STATUS = ['aberto' => 'Aberto', 'em_atendimento' => 'Em atendimento', 'aguardando_terceiros' => 'Aguardando terceiros', 'resolvido' => 'Resolvido'];

    private const SELECT = "SELECT i.*, s.name AS store_name, s.url, c.name AS client_name, u.name AS assigned_name,
          COALESCE(i.duration_seconds, EXTRACT(EPOCH FROM now() - i.started_at)::int) AS current_duration
        FROM incidents i JOIN stores s ON s.id=i.store_id JOIN clients c ON c.id=i.client_id LEFT JOIN users u ON u.id=i.assigned_to";

    public function index(Request $request)
    {
        $status = $request->query('status') ?: null;
        $clientId = $request->query('clientId') ? (int) $request->query('clientId') : null;
        $active = $request->query('active') === '1';
        $limit = min((int) $request->query('limit', 100) ?: 100, 500);

        return DB::select(self::SELECT.'
            WHERE (?::text IS NULL OR i.status=?) AND (?::int IS NULL OR i.client_id=?)
              AND (NOT ?::boolean OR i.status <> \'resolvido\' OR i.recovered_at IS NULL)
            ORDER BY (i.recovered_at IS NULL) DESC, i.started_at DESC LIMIT ?', [$status, $status, $clientId, $clientId, $active ? 'true' : 'false', $limit]);
    }

    public function show(int $id)
    {
        $inc = DB::selectOne(str_replace('SELECT i.*,', 'SELECT i.*, s.status AS store_status,', self::SELECT).' WHERE i.id=?', [$id])
            ?? abort(404, 'Incidente não encontrado');

        return [
            ...(array) $inc,
            'updates' => DB::select('SELECT iu.*, u.name AS user_name FROM incident_updates iu LEFT JOIN users u ON u.id=iu.user_id WHERE iu.incident_id=? ORDER BY iu.created_at, iu.id', [$id]),
            'checks' => DB::select("SELECT * FROM checks WHERE store_id=? AND checked_at BETWEEN ?::timestamptz - interval '10 minutes' AND COALESCE(?::timestamptz, now()) + interval '10 minutes' ORDER BY checked_at DESC LIMIT 100",
                [$inc->store_id, $inc->started_at, $inc->recovered_at]),
        ];
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'status' => 'sometimes|in:aberto,em_atendimento,aguardando_terceiros,resolvido',
            'assigned_to' => 'sometimes|nullable|integer|exists:users,id',
            'note' => 'sometimes|string|max:5000',
        ]);
        $cur = DB::selectOne('SELECT * FROM incidents WHERE id=?', [$id]) ?? abort(404, 'Incidente não encontrado');
        $uid = $request->user()->id;

        DB::transaction(function () use ($data, $cur, $id, $uid) {
            if (isset($data['status']) && $data['status'] !== $cur->status) {
                DB::update("UPDATE incidents SET status=?, resolved_at = CASE WHEN ?='resolvido' THEN now() ELSE NULL END WHERE id=?", [$data['status'], $data['status'], $id]);
                $msg = 'Status alterado de "'.self::STATUS[$cur->status].'" para "'.self::STATUS[$data['status']].'"'.(isset($data['note']) ? ": {$data['note']}" : '');
                DB::table('incident_updates')->insert(['incident_id' => $id, 'user_id' => $uid, 'kind' => 'status', 'message' => $msg]);
            }
            if (array_key_exists('assigned_to', $data) && $data['assigned_to'] !== $cur->assigned_to) {
                DB::table('incidents')->where('id', $id)->update(['assigned_to' => $data['assigned_to']]);
                $who = $data['assigned_to'] ? DB::table('users')->where('id', $data['assigned_to'])->value('name') : null;
                DB::table('incident_updates')->insert(['incident_id' => $id, 'user_id' => $uid, 'kind' => 'status', 'message' => $who ? "Responsável: $who" : 'Responsável removido']);
            }
        });
        Audit::log('atualizou_incidente', 'incident', $id, $data);

        return ['ok' => true];
    }

    public function comment(Request $request, int $id)
    {
        $data = $request->validate(['message' => 'required|string|max:5000']);
        abort_if(! DB::table('incidents')->where('id', $id)->exists(), 404, 'Incidente não encontrado');
        $cid = DB::table('incident_updates')->insertGetId(['incident_id' => $id, 'user_id' => $request->user()->id, 'kind' => 'comment', 'message' => trim($data['message'])]);

        return response()->json(DB::selectOne('SELECT * FROM incident_updates WHERE id=?', [$cid]), 201);
    }
}
