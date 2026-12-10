import { query } from "../db/index.js";

export interface StoreStats {
  store_id: number;
  store_name: string;
  url: string;
  client_id: number;
  client_name: string;
  status: string;
  total_checks: number;
  offline_checks: number;
  unstable_checks: number;
  uptime_pct: number | null;
  avg_ms: number | null;
  max_ms: number | null;
  incidents: number;
  downtime_seconds: number;
}

/** Indicadores por loja num período. Disponibilidade = verificações que não estavam offline. */
export async function storeStats(opts: { from: Date; to: Date; clientId?: number; storeId?: number }): Promise<StoreStats[]> {
  return query<StoreStats>(
    `SELECT s.id AS store_id, s.name AS store_name, s.url, c.id AS client_id, c.name AS client_name, s.status,
       COALESCE(k.total,0)::int AS total_checks, COALESCE(k.off,0)::int AS offline_checks, COALESCE(k.uns,0)::int AS unstable_checks,
       CASE WHEN k.total > 0 THEN round(100.0 * (k.total - k.off) / k.total, 2) END AS uptime_pct,
       round(k.avg_ms)::int AS avg_ms, k.max_ms,
       COALESCE(i.n,0)::int AS incidents, COALESCE(i.down,0)::int AS downtime_seconds
     FROM stores s JOIN clients c ON c.id = s.client_id
     LEFT JOIN LATERAL (
       SELECT count(*) AS total,
              count(*) FILTER (WHERE status='offline') AS off,
              count(*) FILTER (WHERE status='unstable') AS uns,
              avg(response_ms) FILTER (WHERE status <> 'offline') AS avg_ms,
              max(response_ms) FILTER (WHERE status <> 'offline') AS max_ms
       FROM checks WHERE store_id = s.id AND checked_at BETWEEN $1 AND $2
     ) k ON true
     LEFT JOIN LATERAL (
       SELECT count(*) AS n,
              sum(EXTRACT(EPOCH FROM LEAST(COALESCE(recovered_at, now()), $2) - GREATEST(started_at, $1))) FILTER (WHERE severity='critical') AS down
       FROM incidents WHERE store_id = s.id AND started_at <= $2 AND COALESCE(recovered_at, now()) >= $1
     ) i ON true
     WHERE ($3::int IS NULL OR c.id = $3) AND ($4::int IS NULL OR s.id = $4)
     ORDER BY c.name, s.name`,
    [opts.from, opts.to, opts.clientId ?? null, opts.storeId ?? null],
  );
}

/** Série temporal (disponibilidade % e tempo médio) em intervalos fixos. */
export async function series(opts: { hours: number; bucket: string; storeId?: number; clientId?: number }) {
  return query(
    `WITH b AS (
       SELECT generate_series(date_bin($2::interval, now() - make_interval(hours => $1), TIMESTAMPTZ '2000-01-01'),
                              now(), $2::interval) AS t
     )
     SELECT b.t AS time,
       CASE WHEN count(k.id) > 0 THEN round(100.0 * count(k.id) FILTER (WHERE k.status <> 'offline') / count(k.id), 2) END AS uptime,
       round(avg(k.response_ms) FILTER (WHERE k.status <> 'offline'))::int AS avg_ms,
       max(k.response_ms) FILTER (WHERE k.status <> 'offline') AS max_ms,
       count(k.id) FILTER (WHERE k.status='offline')::int AS offline,
       count(k.id) FILTER (WHERE k.status='unstable')::int AS unstable,
       count(k.id)::int AS total
     FROM b
     LEFT JOIN checks k ON date_bin($2::interval, k.checked_at, TIMESTAMPTZ '2000-01-01') = b.t
       AND k.checked_at > now() - make_interval(hours => $1)
       AND ($3::int IS NULL OR k.store_id = $3)
       AND ($4::int IS NULL OR k.store_id IN (SELECT id FROM stores WHERE client_id = $4))
     GROUP BY b.t ORDER BY b.t`,
    [opts.hours, opts.bucket, opts.storeId ?? null, opts.clientId ?? null],
  );
}

/** Linha do tempo: períodos contínuos em que a loja ficou online / instável / offline. */
export async function timeline(storeId: number, hours: number) {
  const rows = await query<{ status: string; start: Date; checks: number }>(
    `SELECT status, min(checked_at) AS start, count(*)::int AS checks FROM (
       SELECT status, checked_at,
         row_number() OVER (ORDER BY checked_at) - row_number() OVER (PARTITION BY status ORDER BY checked_at) AS grp
       FROM checks WHERE store_id=$1 AND checked_at > now() - make_interval(hours => $2)
     ) t GROUP BY status, grp ORDER BY start`,
    [storeId, hours],
  );
  const now = new Date();
  return rows.map((r, i) => ({ status: r.status, start: r.start, end: rows[i + 1]?.start ?? now, checks: r.checks }));
}
