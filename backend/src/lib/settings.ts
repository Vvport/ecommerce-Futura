import { z } from "zod";
import { query } from "../db/index.js";

export const ALERT_TYPES = ["offline", "recovered", "slow", "ssl_expiring", "recurring_failures", "critical_incident"] as const;
export type AlertType = (typeof ALERT_TYPES)[number];

export const ALERT_LABELS: Record<AlertType, string> = {
  offline: "Site ficou offline",
  recovered: "Site voltou a funcionar",
  slow: "Lentidão acima do limite",
  ssl_expiring: "Certificado SSL próximo do vencimento",
  recurring_failures: "Falhas recorrentes",
  critical_incident: "Incidente crítico",
};

export const settingsSchema = z.object({
  // tentativas extras antes de confirmar que o site caiu (evita falso positivo)
  retries: z.number().int().min(0).max(5),
  retryDelaySeconds: z.number().int().min(1).max(60),
  // agrupamento: não repete o mesmo alerta para a mesma loja dentro dessa janela
  alertCooldownMinutes: z.number().int().min(1).max(1440),
  sslWarningDays: z.number().int().min(1).max(90),
  domainWarningDays: z.number().int().min(1).max(180),
  // quantos incidentes em 24h contam como "falhas recorrentes"
  recurringThreshold: z.number().int().min(2).max(50),
  discordTypes: z.array(z.enum(ALERT_TYPES)),
});
export type Settings = z.infer<typeof settingsSchema>;

export const DEFAULT_SETTINGS: Settings = {
  retries: 2,
  retryDelaySeconds: 5,
  alertCooldownMinutes: 30,
  sslWarningDays: 15,
  domainWarningDays: 30,
  recurringThreshold: 3,
  discordTypes: [...ALERT_TYPES],
};

let cache: { value: Settings; at: number } | null = null;

export async function getSettings(): Promise<Settings> {
  if (cache && Date.now() - cache.at < 30_000) return cache.value;
  const rows = await query<{ value: unknown }>("SELECT value FROM settings WHERE key = 'main'");
  const merged = { ...DEFAULT_SETTINGS, ...((rows[0]?.value as object) ?? {}) };
  const value = settingsSchema.parse(merged);
  cache = { value, at: Date.now() };
  return value;
}

export async function saveSettings(s: Settings) {
  await query(
    "INSERT INTO settings(key, value) VALUES ('main', $1) ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value",
    [JSON.stringify(s)],
  );
  cache = null;
}
