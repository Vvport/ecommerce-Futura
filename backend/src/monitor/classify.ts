import type { ErrorType, HttpResult } from "./httpCheck.js";

export type StoreStatus = "online" | "unstable" | "offline";

export interface Classification {
  status: StoreStatus;
  errorType: ErrorType | null;
  reason: string;
}

const OFFLINE_TYPES: ErrorType[] = ["timeout", "dns", "connection", "ssl", "http_5xx", "too_many_redirects", "blocked", "unknown"];

/** Erros que justificam novas tentativas antes de confirmar a queda. */
export function isFailure(r: HttpResult) {
  return !r.ok || r.errorType === "http_5xx";
}

function sameSite(a: string, b: string) {
  const strip = (h: string) => h.replace(/^www\./, "").toLowerCase();
  try {
    return strip(new URL(a).hostname) === strip(new URL(b).hostname);
  } catch {
    return false;
  }
}

/**
 * Regras:
 * - OFFLINE: falhou em todas as tentativas (timeout, DNS, conexão, SSL inválido, erro 5xx...).
 * - INSTÁVEL: respondeu, mas lento, com erro 4xx, redirecionou para outro domínio
 *   ou só funcionou depois de nova tentativa (erro intermitente).
 * - ONLINE: respondeu normalmente dentro do limite de tempo.
 */
export function classify(attempts: HttpResult[], requestedUrl: string, slowThresholdMs: number): Classification {
  const last = attempts[attempts.length - 1];
  if (isFailure(last)) {
    const type = last.errorType && OFFLINE_TYPES.includes(last.errorType) ? last.errorType : "unknown";
    const n = attempts.length;
    return { status: "offline", errorType: type, reason: `${last.errorMessage ?? "Falha"}${n > 1 ? ` (confirmado após ${n} tentativas)` : ""}` };
  }
  if (last.errorType === "http_4xx") return { status: "unstable", errorType: "http_4xx", reason: last.errorMessage ?? `Erro ${last.httpCode}` };
  if (last.redirects.length && !sameSite(requestedUrl, last.finalUrl))
    return { status: "unstable", errorType: "unexpected_redirect", reason: `Redirecionou para outro domínio: ${last.finalUrl}` };
  if (attempts.length > 1)
    return { status: "unstable", errorType: "intermittent", reason: `Erro intermitente: falhou ${attempts.length - 1}x antes de responder (${attempts[0].errorMessage ?? "falha"})` };
  if (last.responseMs != null && last.responseMs > slowThresholdMs)
    return { status: "unstable", errorType: "slow", reason: `Lentidão: ${last.responseMs} ms (limite ${slowThresholdMs} ms)` };
  return { status: "online", errorType: null, reason: "Funcionando normalmente" };
}

export const ERROR_LABELS: Record<string, string> = {
  timeout: "Timeout",
  dns: "Falha de DNS",
  connection: "Falha de conexão",
  ssl: "Erro de SSL",
  http_4xx: "Erro HTTP 4xx",
  http_5xx: "Erro HTTP 5xx",
  too_many_redirects: "Redirecionamentos demais",
  unexpected_redirect: "Redirecionamento inesperado",
  blocked: "URL bloqueada",
  slow: "Lentidão",
  intermittent: "Erro intermitente",
  unknown: "Erro desconhecido",
  ssl_expiring: "SSL perto de vencer",
  domain_expiring: "Domínio perto de vencer",
  offline: "Indisponibilidade",
};
