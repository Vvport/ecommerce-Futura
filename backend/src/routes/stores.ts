import { Router } from "express";
import { z } from "zod";
import { adminOnly } from "../auth/index.js";
import { one, query } from "../db/index.js";
import { audit } from "../lib/audit.js";
import { HttpError, intParam } from "../lib/http.js";
import { getSettings } from "../lib/settings.js";
import { series, timeline } from "../lib/stats.js";
import { parseRange } from "../lib/time.js";
import { checkDomain } from "../monitor/domain.js";
import { validateTargetUrl } from "../monitor/ssrf.js";

export const storesRouter = Router();

storesRouter.get("/", async (req, res) => {
  const status = typeof req.query.status === "string" ? req.query.status : null;
  const clientId = req.query.clientId ? Number(req.query.clientId) : null;
  const q = typeof req.query.q === "string" && req.query.q ? `%${req.query.q}%` : null;
  res.json(
    await query(
      `SELECT s.id, s.name, s.url, s.status, s.status_reason, s.active, s.interval_minutes, s.last_check_at, s.last_response_ms,
         s.last_http_code, s.ssl_valid_to, s.domain_expires_at, s.source, c.id AS client_id, c.name AS client_name,
         (SELECT round(100.0 * count(*) FILTER (WHERE k.status <> 'offline') / NULLIF(count(*),0), 2)
            FROM checks k WHERE k.store_id=s.id AND k.checked_at > now() - interval '24 hours') AS uptime_24h
       FROM stores s JOIN clients c ON c.id=s.client_id
       WHERE ($1::text IS NULL OR s.status=$1) AND ($2::int IS NULL OR c.id=$2)
         AND ($3::text IS NULL OR s.name ILIKE $3 OR s.url ILIKE $3 OR c.name ILIKE $3)
       ORDER BY CASE s.status WHEN 'offline' THEN 0 WHEN 'unstable' THEN 1 WHEN 'unknown' THEN 2 ELSE 3 END, c.name, s.name`,
      [status, clientId, q],
    ),
  );
});

storesRouter.get("/:id", async (req, res) => {
  const id = intParam(req.params.id);
  const s = await one(
    `SELECT s.*, c.name AS client_name, c.external_id AS client_external_id,
       (SELECT round(100.0 * count(*) FILTER (WHERE k.status <> 'offline') / NULLIF(count(*),0), 2)
          FROM checks k WHERE k.store_id=s.id AND k.checked_at > now() - interval '24 hours') AS uptime_24h
     FROM stores s JOIN clients c ON c.id=s.client_id WHERE s.id=$1`,
    [id],
  );
  if (!s) throw new HttpError(404, "Loja não encontrada");
  const incidents = await query("SELECT * FROM incidents WHERE store_id=$1 ORDER BY started_at DESC LIMIT 20", [id]);
  res.json({ ...s, incidents });
});

storesRouter.get("/:id/checks", async (req, res) => {
  const id = intParam(req.params.id);
  const limit = Math.min(Number(req.query.limit) || 50, 500);
  const onlyProblems = req.query.problems === "1";
  res.json(
    await query(
      `SELECT * FROM checks WHERE store_id=$1 ${onlyProblems ? "AND status <> 'online'" : ""} ORDER BY checked_at DESC LIMIT $2`,
      [id, limit],
    ),
  );
});

storesRouter.get("/:id/series", async (req, res) => {
  const id = intParam(req.params.id);
  const r = parseRange(req.query.range);
  res.json(await series({ hours: r.hours, bucket: r.key === "24h" ? "30 minutes" : r.bucket, storeId: id }));
});

storesRouter.get("/:id/timeline", async (req, res) => {
  const id = intParam(req.params.id);
  const r = parseRange(req.query.range);
  res.json(await timeline(id, r.hours));
});

// Verificação do domínio em tempo real (DNS + data de expiração no registro)
storesRouter.get("/:id/domain", async (req, res) => {
  const id = intParam(req.params.id);
  const s = await one("SELECT url FROM stores WHERE id=$1", [id]);
  if (!s) throw new HttpError(404, "Loja não encontrada");
  const settings = await getSettings();
  const d = await checkDomain(new URL(s.url).hostname, settings.domainWarningDays);
  await query(
    "UPDATE stores SET domain_name=$2, domain_expires_at=COALESCE($3, domain_expires_at), domain_registrar=COALESCE($4, domain_registrar), domain_status=$5, domain_checked_at=now() WHERE id=$1",
    [id, d.domain, d.expiresAt, d.registrar, d.status],
  );
  res.json({ ...d, checkedAt: new Date() });
});

// Pede ao worker para verificar agora
storesRouter.post("/:id/check-now", async (req, res) => {
  const id = intParam(req.params.id);
  await query("UPDATE stores SET next_check_at=now(), ssl_checked_at=NULL WHERE id=$1", [id]);
  res.json({ ok: true });
});

const configSchema = z.object({
  name: z.string().min(1).max(200).optional(),
  active: z.boolean().optional(),
  interval_minutes: z.union([z.literal(1), z.literal(3), z.literal(5), z.literal(10)]).optional(),
  timeout_ms: z.number().int().min(2000).max(60000).optional(),
  slow_threshold_ms: z.number().int().min(200).max(60000).optional(),
});

storesRouter.patch("/:id", adminOnly, async (req, res) => {
  const id = intParam(req.params.id);
  const body = configSchema.parse(req.body);
  const fields = Object.entries(body).filter(([, v]) => v !== undefined);
  if (!fields.length) throw new HttpError(400, "Nada para alterar");
  const sets = fields.map(([k], i) => `${k}=$${i + 2}`).join(", ");
  const s = await one(`UPDATE stores SET ${sets}, next_check_at=now() WHERE id=$1 RETURNING *`, [id, ...fields.map(([, v]) => v)]);
  if (!s) throw new HttpError(404, "Loja não encontrada");
  await audit(req, "configurou_loja", "store", id, body);
  res.json(s);
});

// Cadastro manual (para lojas que ainda não estão no sistema interno)
storesRouter.post("/", adminOnly, async (req, res) => {
  const body = configSchema
    .extend({ client_id: z.number().int(), name: z.string().min(1).max(200), url: z.string().max(2000) })
    .parse(req.body);
  try {
    validateTargetUrl(body.url);
  } catch (e: any) {
    throw new HttpError(400, e.message);
  }
  const s = await one(
    `INSERT INTO stores(client_id, source, name, url, interval_minutes, timeout_ms, slow_threshold_ms)
     VALUES ($1,'manual',$2,$3,$4,$5,$6) RETURNING *`,
    [body.client_id, body.name, body.url, body.interval_minutes ?? 5, body.timeout_ms ?? 15000, body.slow_threshold_ms ?? 3000],
  );
  await audit(req, "cadastrou_loja", "store", s.id, body);
  res.status(201).json(s);
});

storesRouter.delete("/:id", adminOnly, async (req, res) => {
  const id = intParam(req.params.id);
  const s = await one("SELECT source, name FROM stores WHERE id=$1", [id]);
  if (!s) throw new HttpError(404, "Loja não encontrada");
  if (s.source !== "manual") throw new HttpError(400, "Lojas sincronizadas do sistema interno não podem ser excluídas aqui. Desative o monitoramento.");
  await query("DELETE FROM stores WHERE id=$1", [id]);
  await audit(req, "excluiu_loja", "store", id, { name: s.name });
  res.json({ ok: true });
});
