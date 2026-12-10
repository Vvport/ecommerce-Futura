import { one, query } from "../db/index.js";
import { getSettings, type AlertType } from "../lib/settings.js";

export interface AlertInput {
  type: AlertType;
  storeId?: number;
  incidentId?: number;
  title: string;
  message: string;
  level: "info" | "success" | "warning" | "critical";
  /** chave para agrupar: o mesmo alerta com a mesma chave não é repetido dentro da janela */
  dedupeKey: string;
  cooldownMinutes?: number;
}

/** Coloca um alerta na fila. O worker envia por e-mail e Discord. */
export async function enqueueAlert(a: AlertInput) {
  const s = await getSettings();
  const cooldown = a.cooldownMinutes ?? s.alertCooldownMinutes;
  const recent = await one(
    "SELECT id FROM notifications WHERE dedupe_key = $1 AND created_at > now() - ($2 || ' minutes')::interval LIMIT 1",
    [a.dedupeKey, String(cooldown)],
  );
  if (recent) return false;
  await query(
    "INSERT INTO notifications(type, store_id, incident_id, dedupe_key, title, message, level) VALUES ($1,$2,$3,$4,$5,$6,$7)",
    [a.type, a.storeId ?? null, a.incidentId ?? null, a.dedupeKey, a.title, a.message, a.level],
  );
  return true;
}
