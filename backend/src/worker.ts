/**
 * Worker de monitoramento: roda separado da API e funciona mesmo com o painel fechado.
 * A "fila" fica no próprio PostgreSQL (coluna next_check_at + FOR UPDATE SKIP LOCKED),
 * então dá para rodar mais de um worker em paralelo sem verificar a mesma loja duas vezes.
 */
import { bootstrap } from "./bootstrap.js";
import { syncClients } from "./clients/sync.js";
import { config } from "./config.js";
import { pool, query } from "./db/index.js";
import { logger } from "./lib/logger.js";
import { runCheck, runSslAndDomainCheck, type StoreRow } from "./monitor/runner.js";
import { dispatchPending } from "./notify/dispatcher.js";

let running = 0;
let stopping = false;

async function claimDueStores(limit: number) {
  if (limit <= 0) return [];
  return query<StoreRow & { domain_checked_at: Date | null; ssl_checked_at: Date | null }>(
    `UPDATE stores s SET next_check_at = now() + make_interval(mins => s.interval_minutes)
     FROM clients c
     WHERE c.id = s.client_id AND s.id IN (
       SELECT id FROM stores WHERE active AND next_check_at <= now() ORDER BY next_check_at LIMIT $1 FOR UPDATE SKIP LOCKED
     )
     RETURNING s.*, c.name AS client_name`,
    [limit],
  );
}

async function tickChecks() {
  if (stopping) return;
  const stores = await claimDueStores(config.WORKER_CONCURRENCY - running);
  for (const store of stores) {
    running++;
    (async () => {
      try {
        const r = await runCheck(store);
        logger.debug({ store: store.name, status: r.classification.status, ms: r.result.responseMs }, "verificação");
        const sslStale = !store.ssl_checked_at || Date.now() - new Date(store.ssl_checked_at).getTime() > 3600_000;
        if (sslStale) await runSslAndDomainCheck(store);
      } catch (e: any) {
        logger.error({ store: store.id, err: e.message }, "erro ao verificar loja");
      } finally {
        running--;
      }
    })();
  }
}

function every(ms: number, name: string, fn: () => Promise<unknown>) {
  let busy = false;
  const run = async () => {
    if (busy || stopping) return;
    busy = true;
    try {
      await fn();
    } catch (e: any) {
      logger.error({ job: name, err: e.message }, "erro em tarefa agendada");
    } finally {
      busy = false;
    }
  };
  run();
  return setInterval(run, ms);
}

async function main() {
  await bootstrap();
  logger.info({ concurrency: config.WORKER_CONCURRENCY }, "worker de monitoramento iniciado");
  const timers = [
    every(5_000, "checks", tickChecks),
    every(10_000, "notificações", dispatchPending),
    every(config.CLIENT_SYNC_MINUTES * 60_000, "sincronizar clientes", syncClients),
    every(24 * 3600_000, "limpeza", async () => {
      await query("DELETE FROM checks WHERE checked_at < now() - make_interval(days => $1)", [config.CHECK_RETENTION_DAYS]);
      await query("DELETE FROM events WHERE created_at < now() - make_interval(days => $1)", [config.CHECK_RETENTION_DAYS]);
      await query("DELETE FROM notifications WHERE created_at < now() - interval '30 days'");
    }),
  ];
  const shutdown = async () => {
    stopping = true;
    timers.forEach(clearInterval);
    logger.info("encerrando worker...");
    const t0 = Date.now();
    while (running > 0 && Date.now() - t0 < 30_000) await new Promise((r) => setTimeout(r, 500));
    await pool.end();
    process.exit(0);
  };
  process.on("SIGTERM", shutdown);
  process.on("SIGINT", shutdown);
}

main().catch((e) => {
  logger.fatal({ err: e.message }, "worker falhou ao iniciar");
  process.exit(1);
});
