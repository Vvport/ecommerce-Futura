import { Router } from "express";
import { z } from "zod";
import { adminOnly } from "../auth/index.js";
import { syncClients } from "../clients/sync.js";
import { one, query } from "../db/index.js";
import { audit } from "../lib/audit.js";
import { HttpError, intParam } from "../lib/http.js";
import { storeStats } from "../lib/stats.js";

export const clientsRouter = Router();

clientsRouter.get("/", async (req, res) => {
  const q = typeof req.query.q === "string" ? `%${req.query.q}%` : null;
  res.json(
    await query(
      `SELECT c.*,
         count(s.id) FILTER (WHERE s.active)::int AS stores,
         count(s.id) FILTER (WHERE s.active AND s.status='online')::int AS online,
         count(s.id) FILTER (WHERE s.active AND s.status='unstable')::int AS unstable,
         count(s.id) FILTER (WHERE s.active AND s.status='offline')::int AS offline,
         (SELECT count(*) FROM incidents i WHERE i.client_id=c.id AND (i.status <> 'resolvido' OR i.recovered_at IS NULL))::int AS active_incidents
       FROM clients c LEFT JOIN stores s ON s.client_id=c.id
       WHERE ($1::text IS NULL OR c.name ILIKE $1 OR c.external_id ILIKE $1 OR c.internal_code ILIKE $1 OR c.email ILIKE $1)
       GROUP BY c.id ORDER BY c.name`,
      [q],
    ),
  );
});

clientsRouter.get("/:id", async (req, res) => {
  const id = intParam(req.params.id);
  const client = await one("SELECT * FROM clients WHERE id=$1", [id]);
  if (!client) throw new HttpError(404, "Cliente não encontrado");
  const now = new Date();
  const stats = await storeStats({ from: new Date(now.getTime() - 30 * 86400000), to: now, clientId: id });
  const stores = await query(
    "SELECT id, name, url, status, status_reason, last_check_at, last_response_ms, interval_minutes, active, ssl_valid_to, domain_expires_at FROM stores WHERE client_id=$1 ORDER BY name",
    [id],
  );
  const incidents = await query(
    `SELECT i.*, s.name AS store_name FROM incidents i JOIN stores s ON s.id=i.store_id WHERE i.client_id=$1 ORDER BY i.started_at DESC LIMIT 20`,
    [id],
  );
  res.json({ ...client, stores, stats30d: stats, incidents });
});

// Os dados cadastrais vêm do sistema interno; aqui só se editam as observações internas.
clientsRouter.patch("/:id", adminOnly, async (req, res) => {
  const id = intParam(req.params.id);
  const body = z.object({ notes: z.string().max(5000).nullable() }).parse(req.body);
  const c = await one("UPDATE clients SET notes=$2 WHERE id=$1 RETURNING *", [id, body.notes]);
  if (!c) throw new HttpError(404, "Cliente não encontrado");
  await audit(req, "editou_cliente", "client", id, body);
  res.json(c);
});

clientsRouter.post("/sync", adminOnly, async (req, res) => {
  const r = await syncClients();
  await audit(req, "sincronizou_clientes", "client", undefined, r);
  res.json(r);
});
