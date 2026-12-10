import bcrypt from "bcryptjs";
import { Router } from "express";
import rateLimit from "express-rate-limit";
import { z } from "zod";
import { clearSession, requireAuth, setSession } from "../auth/index.js";
import { one, query } from "../db/index.js";
import { audit } from "../lib/audit.js";
import { HttpError } from "../lib/http.js";

export const authRouter = Router();

// Limite de tentativas de login (proteção contra força bruta)
const loginLimiter = rateLimit({ windowMs: 15 * 60_000, limit: 10, standardHeaders: true, legacyHeaders: false, message: { error: "Muitas tentativas. Aguarde 15 minutos." } });

export const passwordSchema = z.string().min(8, "A senha precisa ter pelo menos 8 caracteres").max(200);

authRouter.post("/login", loginLimiter, async (req, res) => {
  const { email, password } = z.object({ email: z.string().max(200), password: z.string().max(200) }).parse(req.body);
  const user = await one("SELECT * FROM users WHERE email=$1", [email.trim().toLowerCase()]);
  // compara mesmo se o usuário não existir, para não revelar quais e-mails existem
  const ok = await bcrypt.compare(password, user?.password_hash ?? "$2b$12$invalidinvalidinvalidinvalidinvalidinvalidinvalidinva");
  if (!user || !ok || !user.active) {
    await query("INSERT INTO audit_log(action, entity, details, ip) VALUES ('login_falhou','user',$1,$2)", [JSON.stringify({ email }), req.ip]);
    throw new HttpError(401, "E-mail ou senha incorretos");
  }
  await query("UPDATE users SET last_login_at=now() WHERE id=$1", [user.id]);
  setSession(res, user.id);
  req.user = user;
  await audit(req, "login", "user", user.id);
  res.json({ id: user.id, name: user.name, email: user.email, role: user.role, must_change_password: user.must_change_password });
});

authRouter.post("/logout", (_req, res) => {
  clearSession(res);
  res.json({ ok: true });
});

authRouter.get("/me", requireAuth, (req, res) => res.json(req.user));

authRouter.post("/password", requireAuth, async (req, res) => {
  const { current, next } = z.object({ current: z.string(), next: passwordSchema }).parse(req.body);
  const u = await one("SELECT password_hash FROM users WHERE id=$1", [req.user!.id]);
  if (!(await bcrypt.compare(current, u.password_hash))) throw new HttpError(400, "Senha atual incorreta");
  await query("UPDATE users SET password_hash=$2, must_change_password=false WHERE id=$1", [req.user!.id, await bcrypt.hash(next, 12)]);
  await audit(req, "trocou_senha", "user", req.user!.id);
  res.json({ ok: true });
});
