<?php

namespace App\Http\Controllers;

use App\Support\Fmt;
use App\Support\Stats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController
{
    public function summary()
    {
        $s = DB::selectOne(<<<'SQL'
            SELECT
              (SELECT count(*) FROM clients)::int AS clients,
              (SELECT count(*) FROM stores WHERE active)::int AS stores,
              (SELECT count(*) FROM stores WHERE active AND status='online')::int AS online,
              (SELECT count(*) FROM stores WHERE active AND status='offline')::int AS offline,
              (SELECT count(*) FROM stores WHERE active AND status='unstable')::int AS unstable,
              (SELECT count(*) FROM stores WHERE active AND status='unknown')::int AS unknown,
              (SELECT count(*) FROM incidents WHERE status <> 'resolvido' OR recovered_at IS NULL)::int AS active_incidents,
              (SELECT count(*) FROM servers WHERE active AND status IN ('attack','silent'))::int AS servers_alert,
              (SELECT round(100.0 * count(*) FILTER (WHERE status <> 'offline') / NULLIF(count(*),0), 2)::float FROM checks WHERE checked_at > now() - interval '24 hours') AS availability_24h,
              (SELECT round(avg(response_ms) FILTER (WHERE status <> 'offline'))::int FROM checks WHERE checked_at > now() - interval '24 hours') AS avg_response_ms_24h
        SQL);
        $attention = DB::select(<<<'SQL'
            SELECT s.id, s.name, s.url, s.status, s.status_reason, s.status_changed_at, s.last_response_ms, c.name AS client_name
            FROM stores s JOIN clients c ON c.id=s.client_id
            WHERE s.active AND s.status IN ('offline','unstable')
            ORDER BY CASE s.status WHEN 'offline' THEN 0 ELSE 1 END, s.status_changed_at
        SQL);

        return [...(array) $s, 'attention' => $attention];
    }

    public function series(Request $request)
    {
        $r = Fmt::range($request->query('range'));

        return Stats::series($r['hours'], $r['bucket']);
    }

    public function events(Request $request)
    {
        $limit = min((int) $request->query('limit', 20) ?: 20, 100);

        return DB::select(<<<'SQL'
            SELECT e.*, s.name AS store_name, c.name AS client_name FROM events e
            LEFT JOIN stores s ON s.id=e.store_id LEFT JOIN clients c ON c.id=e.client_id
            ORDER BY e.created_at DESC LIMIT ?
        SQL, [$limit]);
    }
}
