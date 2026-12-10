import bcrypt from "bcryptjs";
import { syncClients } from "./clients/sync.js";
import { config } from "./config.js";
import { one, pool, query, tx } from "./db/index.js";
import { migrate } from "./db/migrate.js";
import { logger } from "./lib/logger.js";
import { ALERT_TYPES } from "./lib/settings.js";

export async function ensureAdmin() {
  const exists = await one("SELECT id FROM users LIMIT 1");
  if (exists) return;
  const hash = await bcrypt.hash(config.ADMIN_PASSWORD, 12);
  const u = await one(
    "INSERT INTO users(name, email, password_hash, role, must_change_password) VALUES ($1,$2,$3,'admin',true) RETURNING id",
    [config.ADMIN_NAME, config.ADMIN_EMAIL.toLowerCase(), hash],
  );
  for (const t of ALERT_TYPES) await query("INSERT INTO alert_subscriptions(user_id, type) VALUES ($1,$2)", [u.id, t]);
  logger.warn({ email: config.ADMIN_EMAIL }, "usuário administrador criado. Troque a senha no primeiro acesso.");
}

/** Gera 30 dias de histórico fictício para a demonstração (só se ainda não houver histórico). */
export async function generateDemoHistory() {
  const has = await one("SELECT 1 FROM checks LIMIT 1");
  if (has) return;
  const stores = await query("SELECT s.*, c.name AS client_name FROM stores s JOIN clients c ON c.id=s.client_id");
  const STEP_MIN = 30;
  const points = (30 * 24 * 60) / STEP_MIN;
  let seed = 42;
  const rand = () => ((seed = (seed * 1103515245 + 12345) % 2147483648) / 2147483648);

  for (const s of stores) {
    const u = s.url as string;
    const profile = u.includes("delay") ? "slow" : u.includes("status/5") ? "bad" : u.includes("badssl") || u.includes("ficticia") ? "broken" : "good";
    const base = profile === "slow" ? 2600 : profile === "good" ? 350 : 700;
    const rows: any[] = [];
    let outage = 0;
    let outageStatus = "offline";
    for (let i = points; i > 0; i--) {
      const t = new Date(Date.now() - i * STEP_MIN * 60000);
      let status = "online";
      let ms = Math.round(base * (0.6 + rand() * 0.8));
      let code: number | null = 200;
      let err: string | null = null;
      let etype: string | null = null;
      if (outage > 0) {
        outage--;
        status = outageStatus;
      } else {
        const r = rand();
        const pOff = profile === "bad" ? 0.03 : profile === "broken" ? 0.015 : 0.0015;
        const pSlow = profile === "slow" ? 0.25 : 0.006;
        if (r < pOff) {
          outage = Math.floor(rand() * 5);
          outageStatus = "offline";
          status = "offline";
        } else if (r < pOff + pSlow) {
          status = "unstable";
          outageStatus = "unstable";
          outage = Math.floor(rand() * 2);
        }
      }
      if (status === "offline") {
        const kind = rand();
        if (kind < 0.5) { code = 503; etype = "http_5xx"; err = "Servidor respondeu com erro 503 (confirmado após 3 tentativas)"; }
        else if (kind < 0.8) { code = null; ms = 15000; etype = "timeout"; err = "Tempo limite excedido (timeout) (confirmado após 3 tentativas)"; }
        else { code = null; ms = 0; etype = "connection"; err = "Falha de conexão (ECONNREFUSED) (confirmado após 3 tentativas)"; }
      } else if (status === "unstable") {
        ms = Math.round(s.slow_threshold_ms * (1.1 + rand()));
        etype = "slow";
        err = `Lentidão: ${ms} ms (limite ${s.slow_threshold_ms} ms)`;
      }
      rows.push([s.id, t, status, code, ms || null, etype, err]);
    }

    await tx(async (db) => {
      for (let i = 0; i < rows.length; i += 500) {
        const chunk = rows.slice(i, i + 500);
        const values: unknown[] = [];
        const ph = chunk.map((r, j) => {
          values.push(...r);
          const b = j * 7;
          return `($${b + 1},$${b + 2},$${b + 3},$${b + 4},$${b + 5},$${b + 6},$${b + 7})`;
        });
        await db.query(`INSERT INTO checks(store_id, checked_at, status, http_code, response_ms, error_type, error_message) VALUES ${ph.join(",")}`, values);
      }
      // cria incidentes já resolvidos para cada período de problema
      let start: any = null;
      for (let i = 0; i < rows.length; i++) {
        const r = rows[i];
        const bad = r[2] !== "online";
        if (bad && !start) start = r;
        const isLast = i === rows.length - 1;
        if (start && (!bad || isLast)) {
          if (isLast && bad) break; // deixa o problema atual para o monitor real
          const end = r[1] as Date;
          const dur = Math.round((end.getTime() - (start[1] as Date).getTime()) / 1000);
          const sev = start[2] === "offline" ? "critical" : "warning";
          const label = start[2] === "offline" ? "Indisponibilidade" : "Lentidão";
          const { rows: inc } = await db.query(
            `INSERT INTO incidents(store_id, client_id, type, severity, status, title, http_code, response_ms, started_at, last_seen_at, recovered_at, resolved_at, duration_seconds)
             VALUES ($1,$2,$3,$4,'resolvido',$5,$6,$7,$8,$9,$9,$9,$10) RETURNING id`,
            [s.id, s.client_id, start[5], sev, `${label} em ${s.name}`, start[3], start[4], start[1], end, dur],
          );
          await db.query("INSERT INTO incident_updates(incident_id, kind, message, created_at) VALUES ($1,'system',$2,$3), ($1,'system',$4,$5)", [
            inc[0].id, `Incidente aberto automaticamente: ${start[6]}`, start[1], `Loja voltou a funcionar.`, end,
          ]);
          await db.query("INSERT INTO events(store_id, client_id, type, level, message, created_at) VALUES ($1,$2,$3,$4,$5,$6), ($1,$2,'recovered','success',$7,$8)", [
            s.id, s.client_id, start[5], sev, `${s.name} (${s.client_name}): ${start[6]}`, start[1], `${s.name} (${s.client_name}) voltou a funcionar`, end,
          ]);
          start = null;
        }
      }
    });
  }
  logger.info({ stores: stores.length }, "histórico de demonstração gerado (30 dias)");
}

export async function bootstrap() {
  await migrate();
  // API e worker sobem juntos: a trava garante que só um faz a preparação inicial
  const lock = await pool.connect();
  try {
    await lock.query("SELECT pg_advisory_lock(424243)");
    await ensureAdmin();
    const hasClients = await one("SELECT 1 FROM clients LIMIT 1");
    if (!hasClients) {
      try {
        await syncClients();
      } catch (e: any) {
        logger.error({ err: e.message }, "falha na primeira sincronização de clientes");
      }
    }
    if (config.DEMO_HISTORY) await generateDemoHistory();
  } finally {
    await lock.query("SELECT pg_advisory_unlock(424243)").catch(() => {});
    lock.release();
  }
}
