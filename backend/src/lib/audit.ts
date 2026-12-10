import type { Request } from "express";
import { query } from "../db/index.js";

export async function audit(req: Request, action: string, entity?: string, entityId?: string | number, details?: unknown) {
  await query(
    "INSERT INTO audit_log(user_id, action, entity, entity_id, details, ip) VALUES ($1,$2,$3,$4,$5,$6)",
    [req.user?.id ?? null, action, entity ?? null, entityId != null ? String(entityId) : null, details ? JSON.stringify(details) : null, req.ip ?? null],
  );
}
