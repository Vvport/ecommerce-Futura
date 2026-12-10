import { Router } from "express";
import { z } from "zod";
import { one, query, tx } from "../db/index.js";
import { audit } from "../lib/audit.js";
import { HttpError, intParam } from "../lib/http.js";

export const incidentsRouter = Router();

export const STATUS_LABELS: Record<string, string> = {
  aberto: "Aberto",
  em_atendimento: "Em atendimento",
  aguardando_terceiros: "Aguardando terceiros",
  resolvido: "Resolvido",
};

incidentsRouter.get("/", async (req, res) => {
  const status = typeof req.query.status === "string" && req.query.status ? req.query.status : null;
  const clientId = req.query.clientId ? Number(req.query.clientId) : null;
  const active = req.query.active === "1";
  const limit = Math.min(Number(req.query.limit) || 100, 500);
  res.json(
    await query(
      `SELECT i.*, s.name AS store_name, s.url, c.name AS client_name, u.name AS assigned_name,
         COALESCE(i.duration_seconds, EXTRACT(EPOCH FROM now() - i.started_at)::int) AS current_duration
       FROM incidents i JOIN stores s ON s.id=i.store_id JOIN clients c ON c.id=i.client_id
       LEFT JOIN users u ON u.id=i.assigned_to
       WHERE ($1::text IS NULL OR i.status=$1) AND ($2::int IS NULL OR i.client_id=$2)
         AND (NOT $3 OR i.status <> 'resolvido' OR i.recovered_at IS NULL)
       ORDER BY (i.recovered_at IS NULL) DESC, i.started_at DESC LIMIT $4`,
      [status, clientId, active, limit],
    ),
  );
});

incidentsRouter.get("/:id", async (req, res) => {
  const id = intParam(req.params.id);
  const inc = await one(
    `SELECT i.*, s.name AS store_name, s.url, s.status AS store_status, c.name AS client_name, u.name AS assigned_name,
       COALESCE(i.duration_seconds, EXTRACT(EPOCH FROM now() - i.started_at)::int) AS current_duration
     FROM incidents i JOIN stores s ON s.id=i.store_id JOIN clients c ON c.id=i.client_id
     LEFT JOIN users u ON u.id=i.assigned_to WHERE i.id=$1`,
    [id],
  );
  if (!inc) throw new HttpError(404, "Incidente não encontrado");
  const updates = await query(
    `SELECT iu.*, u.name AS user_name FROM incident_updates iu LEFT JOIN users u ON u.id=iu.user_id
     WHERE iu.incident_id=$1 ORDER BY iu.created_at`,
    [id],
  );
  const checks = await query(
    `SELECT * FROM checks WHERE store_id=$1 AND checked_at BETWEEN $2::timestamptz - interval '10 minutes' AND COALESCE($3, now()) + interval '10 minutes'
     ORDER BY checked_at DESC LIMIT 100`,
    [inc.store_id, inc.started_at, inc.recovered_at],
  );
  res.json({ ...inc, updates, checks });
});

incidentsRouter.patch("/:id", async (req, res) => {
  const id = intParam(req.params.id);
  const body = z
    .object({
      status: z.enum(["aberto", "em_atendimento", "aguardando_terceiros", "resolvido"]).optional(),
      assigned_to: z.number().int().nullable().optional(),
      note: z.string().max(5000).optional(),
    })
    .parse(req.body);
  const cur = await one("SELECT * FROM incidents WHERE id=$1", [id]);
  if (!cur) throw new HttpError(404, "Incidente não encontrado");

  await tx(async (db) => {
    if (body.status && body.status !== cur.status) {
      await db.query(
        `UPDATE incidents SET status=$2, resolved_at = CASE WHEN $2='resolvido' THEN now() ELSE NULL END WHERE id=$1`,
        [id, body.status],
      );
      const msg = `Status alterado de "${STATUS_LABELS[cur.status]}" para "${STATUS_LABELS[body.status]}"${body.note ? `: ${body.note}` : ""}`;
      await db.query("INSERT INTO incident_updates(incident_id, user_id, kind, message) VALUES ($1,$2,'status',$3)", [id, req.user!.id, msg]);
    }
    if (body.assigned_to !== undefined && body.assigned_to !== cur.assigned_to) {
      await db.query("UPDATE incidents SET assigned_to=$2 WHERE id=$1", [id, body.assigned_to]);
      const who = body.assigned_to ? (await db.query("SELECT name FROM users WHERE id=$1", [body.assigned_to])).rows[0]?.name : null;
      await db.query("INSERT INTO incident_updates(incident_id, user_id, kind, message) VALUES ($1,$2,'status',$3)", [
        id,
        req.user!.id,
        who ? `Responsável: ${who}` : "Responsável removido",
      ]);
    }
  });
  await audit(req, "atualizou_incidente", "incident", id, body);
  res.json({ ok: true });
});

incidentsRouter.post("/:id/comments", async (req, res) => {
  const id = intParam(req.params.id);
  const { message } = z.object({ message: z.string().trim().min(1).max(5000) }).parse(req.body);
  const exists = await one("SELECT 1 FROM incidents WHERE id=$1", [id]);
  if (!exists) throw new HttpError(404, "Incidente não encontrado");
  const c = await one("INSERT INTO incident_updates(incident_id, user_id, kind, message) VALUES ($1,$2,'comment',$3) RETURNING *", [id, req.user!.id, message]);
  res.status(201).json(c);
});
