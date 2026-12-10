export function formatDuration(seconds: number | null | undefined): string {
  if (seconds == null) return "-";
  const s = Math.max(0, Math.round(seconds));
  const d = Math.floor(s / 86400);
  const h = Math.floor((s % 86400) / 3600);
  const m = Math.floor((s % 3600) / 60);
  const parts: string[] = [];
  if (d) parts.push(`${d}d`);
  if (h) parts.push(`${h}h`);
  if (m) parts.push(`${m}min`);
  if (!parts.length) parts.push(`${s % 60}s`);
  return parts.join(" ");
}

export const RANGES = { "24h": 24, "7d": 24 * 7, "30d": 24 * 30 } as const;
export type RangeKey = keyof typeof RANGES;

export function parseRange(v: unknown): { key: RangeKey; hours: number; bucket: string } {
  const key = (typeof v === "string" && v in RANGES ? v : "24h") as RangeKey;
  const bucket = key === "24h" ? "1 hour" : key === "7d" ? "6 hours" : "1 day";
  return { key, hours: RANGES[key], bucket };
}
