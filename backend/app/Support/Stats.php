<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class Stats
{
    /** Indicadores por loja num período. Disponibilidade = verificações que não estavam offline. */
    public static function stores(string $from, string $to, ?int $clientId = null, ?int $storeId = null): array
    {
        return DB::select(<<<'SQL'
            SELECT s.id AS store_id, s.name AS store_name, s.url, c.id AS client_id, c.name AS client_name, s.status,
              COALESCE(k.total,0)::int AS total_checks, COALESCE(k.off,0)::int AS offline_checks, COALESCE(k.uns,0)::int AS unstable_checks,
              CASE WHEN k.total > 0 THEN round(100.0 * (k.total - k.off) / k.total, 2)::float END AS uptime_pct,
              round(k.avg_ms)::int AS avg_ms, k.max_ms,
              COALESCE(i.n,0)::int AS incidents, COALESCE(i.down,0)::int AS downtime_seconds
            FROM stores s JOIN clients c ON c.id = s.client_id
            LEFT JOIN LATERAL (
              SELECT count(*) AS total,
                     count(*) FILTER (WHERE status='offline') AS off,
                     count(*) FILTER (WHERE status='unstable') AS uns,
                     avg(response_ms) FILTER (WHERE status <> 'offline') AS avg_ms,
                     max(response_ms) FILTER (WHERE status <> 'offline') AS max_ms
              FROM checks WHERE store_id = s.id AND checked_at BETWEEN :from1 AND :to1
            ) k ON true
            LEFT JOIN LATERAL (
              SELECT count(*) AS n,
                     sum(EXTRACT(EPOCH FROM LEAST(COALESCE(recovered_at, now()), :to2::timestamptz) - GREATEST(started_at, :from2::timestamptz))) FILTER (WHERE severity='critical') AS down
              FROM incidents WHERE store_id = s.id AND started_at <= :to3 AND COALESCE(recovered_at, now()) >= :from3
            ) i ON true
            WHERE (:client1::int IS NULL OR c.id = :client2) AND (:store1::int IS NULL OR s.id = :store2)
            ORDER BY c.name, s.name
        SQL, [
            'from1' => $from, 'to1' => $to, 'from2' => $from, 'to2' => $to, 'from3' => $from, 'to3' => $to,
            'client1' => $clientId, 'client2' => $clientId, 'store1' => $storeId, 'store2' => $storeId,
        ]);
    }

    /** Série temporal (disponibilidade % e tempo médio) em intervalos fixos. */
    public static function series(int $hours, string $bucket, ?int $storeId = null, ?int $clientId = null): array
    {
        return DB::select(<<<'SQL'
            WITH b AS (
              SELECT generate_series(date_bin(:bucket1::interval, now() - make_interval(hours => :hours1), TIMESTAMPTZ '2000-01-01'),
                                     now(), :bucket2::interval) AS t
            )
            SELECT b.t AS time,
              CASE WHEN count(k.id) > 0 THEN round(100.0 * count(k.id) FILTER (WHERE k.status <> 'offline') / count(k.id), 2)::float END AS uptime,
              round(avg(k.response_ms) FILTER (WHERE k.status <> 'offline'))::int AS avg_ms,
              max(k.response_ms) FILTER (WHERE k.status <> 'offline') AS max_ms,
              count(k.id) FILTER (WHERE k.status='offline')::int AS offline,
              count(k.id) FILTER (WHERE k.status='unstable')::int AS unstable,
              count(k.id)::int AS total
            FROM b
            LEFT JOIN checks k ON date_bin(:bucket3::interval, k.checked_at, TIMESTAMPTZ '2000-01-01') = b.t
              AND k.checked_at > now() - make_interval(hours => :hours2)
              AND (:store1::int IS NULL OR k.store_id = :store2)
              AND (:client1::int IS NULL OR k.store_id IN (SELECT id FROM stores WHERE client_id = :client2))
            GROUP BY b.t ORDER BY b.t
        SQL, [
            'bucket1' => $bucket, 'bucket2' => $bucket, 'bucket3' => $bucket, 'hours1' => $hours, 'hours2' => $hours,
            'store1' => $storeId, 'store2' => $storeId, 'client1' => $clientId, 'client2' => $clientId,
        ]);
    }

    /** Linha do tempo: períodos contínuos em que a loja ficou online / instável / offline. */
    public static function timeline(int $storeId, int $hours): array
    {
        $rows = DB::select(<<<'SQL'
            SELECT status, min(checked_at) AS start, count(*)::int AS checks FROM (
              SELECT status, checked_at,
                row_number() OVER (ORDER BY checked_at) - row_number() OVER (PARTITION BY status ORDER BY checked_at) AS grp
              FROM checks WHERE store_id = ? AND checked_at > now() - make_interval(hours => ?)
            ) t GROUP BY status, grp ORDER BY start
        SQL, [$storeId, $hours]);
        $now = now()->toIso8601String();
        $out = [];
        foreach ($rows as $i => $r) {
            $out[] = ['status' => $r->status, 'start' => $r->start, 'end' => $rows[$i + 1]->start ?? $now, 'checks' => $r->checks];
        }

        return $out;
    }
}
