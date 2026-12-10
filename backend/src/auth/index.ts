import type { NextFunction, Request, Response } from "express";
import jwt from "jsonwebtoken";
import { config } from "../config.js";
import { one } from "../db/index.js";

export type Role = "admin" | "support";
export interface AuthUser {
  id: number;
  name: string;
  email: string;
  role: Role;
  must_change_password: boolean;
}

declare global {
  namespace Express {
    interface Request {
      user?: AuthUser;
    }
  }
}

export const COOKIE = "monitorly_session";
const TTL_HOURS = 12;

export function setSession(res: Response, userId: number) {
  const token = jwt.sign({ sub: String(userId) }, config.JWT_SECRET, { expiresIn: `${TTL_HOURS}h` });
  res.cookie(COOKIE, token, {
    httpOnly: true,
    sameSite: "strict",
    secure: config.COOKIE_SECURE || false,
    maxAge: TTL_HOURS * 3600_000,
    path: "/",
  });
}

export function clearSession(res: Response) {
  res.clearCookie(COOKIE, { path: "/" });
}

export async function requireAuth(req: Request, res: Response, next: NextFunction) {
  const token = req.cookies?.[COOKIE];
  if (!token) return res.status(401).json({ error: "Não autenticado" });
  try {
    const payload = jwt.verify(token, config.JWT_SECRET) as { sub: string };
    const user = await one<AuthUser>(
      "SELECT id, name, email, role, must_change_password FROM users WHERE id=$1 AND active",
      [Number(payload.sub)],
    );
    if (!user) return res.status(401).json({ error: "Sessão inválida" });
    req.user = user;
    next();
  } catch {
    return res.status(401).json({ error: "Sessão expirada" });
  }
}

export function requireRole(...roles: Role[]) {
  return (req: Request, res: Response, next: NextFunction) => {
    if (!req.user || !roles.includes(req.user.role)) return res.status(403).json({ error: "Sem permissão" });
    next();
  };
}

export const adminOnly = requireRole("admin");
