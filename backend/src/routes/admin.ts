import bcrypt from "bcryptjs";
import crypto from "node:crypto";
import { Router } from "express";
import { z } from "zod";
import { one, query, tx } from "../db/index.js";
import { audit } from "../lib/audit.js";
import { HttpError, intParam } from "../lib/http.js";
import { ALERT_LABELS, ALERT_TYPES, getSettings, saveSettings, settingsSchema } from "../lib/settings.js";
import { sendTest } from "../notify/dispatcher.js";
import { config } from "../config.js";
import { passwordSchema } from "./auth.js";

// Tudo aqui exige perfil Administrador (aplicado em app.ts)
export const adminRouter = Router();

// ---------- Funcionários
adminRouter.get("/users", async (_req, res) => {
  res.json(
    await query(
      `SELECT u.id, u.name, u.email, u.role, u.active, u.last_login_at, u.created_at,
         COALESCE(array_agg(a.type) FILTER (WHERE a.type IS NOT NULL), '{}') AS alerts
       FROM users u LEFT JOIN alert_subscriptions a ON a.user_id=u.id GROUP BY u.id ORDER BY u.name`,
    ),
  );
});

const userSchema = z.object({
  name: z.string().trim().min(2).max(120),
  email: z.string().trim().toLowerCase().email().max(200),
  role: z.enum(["admin", "support"]),
  active: z.boolean().default(true),
  alerts: z.array(z.enum(ALERT_TYPES)).default([]),
});

adminRouter.post("/users", async (req, res) => {
  const body = userSchema.extend({ password: passwordSchema.optional() }).parse(req.body);
  const password = body.password ?? crypto.randomBytes(9).toString("base64url");
  const exists = await one("SELECT 1 FROM users WHERE email=$1", [body.email]);
  if (exists) throw new HttpError(409, "Já existe um funcionário com este e-mail");
  const u = await tx(async (db) => {
    const { rows } = await db.query(
      "INSERT INTO users(name, email, password_hash, role, active, must_change_password) VALUES ($1,$2,$3,$4,$5,true) RETURNING id, name, email, role, active",
      [body.name, body.email, await bcrypt.hash(password, 12), body.role, body.active],
    );
    for (const t of body.alerts) await db.query("INSERT INTO alert_subscriptions(user_id, type) VALUES ($1,$2)", [rows[0].id, t]);
    return rows[0];
  });
  await audit(req, "cadastrou_funcionario", "user", u.id, { name: body.name, email: body.email, role: body.role });
  // senha provisória é mostrada uma única vez para o admin repassar
  res.status(201).json({ ...u, temporaryPassword: body.password ? undefined : password });
});

adminRouter.put("/users/:id", async (req, res) => {
  const id = intParam(req.params.id);
  const body = userSchema.parse(req.body);
  if (id === req.user!.id && (body.role !== "admin" || !body.active)) throw new HttpError(400, "Você não pode remover seu próprio acesso de administrador");
  const u = await tx(async (db) => {
    const { rows } = await db.query("UPDATE users SET name=$2, email=$3, role=$4, active=$5 WHERE id=$1 RETURNING id, name, email, role, active", [
      id, body.name, body.email, body.role, body.active,
    ]);
    if (!rows[0]) throw new HttpError(404, "Funcionário não encontrado");
    await db.query("DELETE FROM alert_subscriptions WHERE user_id=$1", [id]);
    for (const t of body.alerts) await db.query("INSERT INTO alert_subscriptions(user_id, type) VALUES ($1,$2)", [id, t]);
    return rows[0];
  });
  await audit(req, "editou_funcionario", "user", id, body);
  res.json(u);
});

adminRouter.post("/users/:id/reset-password", async (req, res) => {
  const id = intParam(req.params.id);
  const password = crypto.randomBytes(9).toString("base64url");
  const u = await one("UPDATE users SET password_hash=$2, must_change_password=true WHERE id=$1 RETURNING id", [id, await bcrypt.hash(password, 12)]);
  if (!u) throw new HttpError(404, "Funcionário não encontrado");
  await audit(req, "resetou_senha", "user", id);
  res.json({ temporaryPassword: password });
});

// ---------- Configurações
adminRouter.get("/settings", async (_req, res) => {
  res.json({
    settings: await getSettings(),
    alertTypes: ALERT_TYPES.map((t) => ({ type: t, label: ALERT_LABELS[t] })),
    channels: { email: Boolean(config.SMTP_HOST), discord: Boolean(config.DISCORD_WEBHOOK_URL) },
    clientSource: config.CLIENT_SOURCE,
  });
});

adminRouter.put("/settings", async (req, res) => {
  const s = settingsSchema.parse(req.body);
  await saveSettings(s);
  await audit(req, "alterou_configuracoes", "settings", "main", s);
  res.json(s);
});

adminRouter.post("/settings/test", async (req, res) => {
  const { channel } = z.object({ channel: z.enum(["email", "discord"]) }).parse(req.body);
  try {
    await sendTest(channel, req.user!.email);
  } catch (e: any) {
    throw new HttpError(400, e.message);
  }
  res.json({ ok: true });
});

adminRouter.get("/notifications", async (_req, res) => {
  res.json(await query("SELECT id, type, title, status, attempts, last_error, created_at, sent_at FROM notifications ORDER BY created_at DESC LIMIT 100"));
});

// ---------- Auditoria
adminRouter.get("/audit", async (req, res) => {
  const limit = Math.min(Number(req.query.limit) || 100, 500);
  res.json(
    await query(
      "SELECT a.*, u.name AS user_name FROM audit_log a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.created_at DESC LIMIT $1",
      [limit],
    ),
  );
});
