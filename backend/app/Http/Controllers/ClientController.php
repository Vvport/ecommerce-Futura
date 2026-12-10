<?php

namespace App\Http\Controllers;

use App\Clients\ClientSync;
use App\Support\Audit;
use App\Support\Stats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClientController
{
    public function index(Request $request)
    {
        $q = $request->filled('q') ? '%'.$request->query('q').'%' : null;

        return DB::select(<<<'SQL'
            SELECT c.*,
              count(s.id) FILTER (WHERE s.active)::int AS stores,
              count(s.id) FILTER (WHERE s.active AND s.status='online')::int AS online,
              count(s.id) FILTER (WHERE s.active AND s.status='unstable')::int AS unstable,
              count(s.id) FILTER (WHERE s.active AND s.status='offline')::int AS offline,
              (SELECT count(*) FROM incidents i WHERE i.client_id=c.id AND (i.status <> 'resolvido' OR i.recovered_at IS NULL))::int AS active_incidents
            FROM clients c LEFT JOIN stores s ON s.client_id=c.id
            WHERE (?::text IS NULL OR c.name ILIKE ? OR c.external_id ILIKE ? OR c.internal_code ILIKE ? OR c.email ILIKE ?)
            GROUP BY c.id ORDER BY c.name
        SQL, [$q, $q, $q, $q, $q]);
    }

    public function show(int $id)
    {
        $client = DB::selectOne('SELECT * FROM clients WHERE id=?', [$id]) ?? abort(404, 'Cliente não encontrado');

        return [
            ...(array) $client,
            'status_url' => StatusPageController::url($client->status_token),
            'stores' => DB::select('SELECT id, name, url, status, status_reason, last_check_at, last_response_ms, interval_minutes, active, ssl_valid_to, domain_expires_at FROM stores WHERE client_id=? ORDER BY name', [$id]),
            'stats30d' => Stats::stores(now()->subDays(30)->toIso8601String(), now()->toIso8601String(), $id),
            'incidents' => DB::select('SELECT i.*, s.name AS store_name FROM incidents i JOIN stores s ON s.id=i.store_id WHERE i.client_id=? ORDER BY i.started_at DESC LIMIT 20', [$id]),
        ];
    }

    /** Os dados cadastrais vêm do sistema interno; aqui só se editam as observações internas. */
    public function update(Request $request, int $id)
    {
        $data = $request->validate(['notes' => 'nullable|string|max:5000']);
        $n = DB::table('clients')->where('id', $id)->update(['notes' => $data['notes']]);
        abort_if(! $n, 404, 'Cliente não encontrado');
        Audit::log('editou_cliente', 'client', $id, $data);

        return DB::selectOne('SELECT * FROM clients WHERE id=?', [$id]);
    }

    public function sync()
    {
        $r = ClientSync::run();
        Audit::log('sincronizou_clientes', 'client', null, $r);

        return $r;
    }
}
