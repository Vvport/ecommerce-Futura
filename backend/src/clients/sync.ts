import { tx } from "../db/index.js";
import { logger } from "../lib/logger.js";
import { validateTargetUrl } from "../monitor/ssrf.js";
import { getClientSource } from "./source.js";

/** Copia clientes e lojas do sistema interno para o banco do Monitorly. */
export async function syncClients() {
  const source = getClientSource();
  const clients = await source.fetchClients();
  let stores = 0;
  const skipped: string[] = [];
  await tx(async (db) => {
    for (const c of clients) {
      const { rows } = await db.query(
        `INSERT INTO clients(external_id, internal_code, name, email, phone, status, notes, synced_at)
         VALUES ($1,$2,$3,$4,$5,$6,$7,now())
         ON CONFLICT (external_id) DO UPDATE SET internal_code=EXCLUDED.internal_code, name=EXCLUDED.name, email=EXCLUDED.email,
           phone=EXCLUDED.phone, status=EXCLUDED.status, synced_at=now(),
           notes = COALESCE(clients.notes, EXCLUDED.notes)
         RETURNING id`,
        [c.externalId, c.internalCode ?? null, c.name, c.email ?? null, c.phone ?? null, c.status, c.notes ?? null],
      );
      const clientId = rows[0].id;
      for (const s of c.stores) {
        try {
          validateTargetUrl(s.url);
        } catch (e: any) {
          skipped.push(`${s.name}: ${e.message}`);
          continue;
        }
        // URL e nome vêm do sistema interno; intervalo/limites, se já ajustados no painel, são mantidos
        await db.query(
          `INSERT INTO stores(client_id, external_id, source, name, url, interval_minutes, slow_threshold_ms)
           VALUES ($1,$2,'sync',$3,$4,$5,$6)
           ON CONFLICT (external_id) DO UPDATE SET client_id=EXCLUDED.client_id, name=EXCLUDED.name, url=EXCLUDED.url`,
          [clientId, s.externalId, s.name, s.url, s.intervalMinutes ?? 5, s.slowThresholdMs ?? 3000],
        );
        stores++;
      }
    }
  });
  logger.info({ source: source.name, clients: clients.length, stores, skipped }, "clientes sincronizados");
  return { source: source.name, clients: clients.length, stores, skipped };
}
