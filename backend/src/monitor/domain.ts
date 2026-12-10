import dns from "node:dns";
import { parse } from "tldts";

export interface DomainInfo {
  domain: string | null;
  resolves: boolean;
  expiresAt: Date | null;
  registrar: string | null;
  status: "ok" | "expiring" | "expired" | "unresolved" | "unknown";
  error: string | null;
}

const RDAP_BOOTSTRAP = "https://rdap.org/domain/";

/** Verifica se o domínio resolve (DNS) e consulta a data de expiração via RDAP (registro.br, Verisign etc). */
export async function checkDomain(hostname: string, warningDays: number): Promise<DomainInfo> {
  const parsed = parse(hostname);
  const domain = parsed.domain ?? null;
  let resolves = true;
  try {
    await dns.promises.lookup(hostname);
  } catch {
    resolves = false;
  }
  if (!domain) return { domain, resolves, expiresAt: null, registrar: null, status: resolves ? "unknown" : "unresolved", error: "Domínio não reconhecido" };

  let expiresAt: Date | null = null;
  let registrar: string | null = null;
  let error: string | null = null;
  try {
    const ctrl = new AbortController();
    const t = setTimeout(() => ctrl.abort(), 10000);
    const res = await fetch(RDAP_BOOTSTRAP + encodeURIComponent(domain), {
      headers: { accept: "application/rdap+json" },
      signal: ctrl.signal,
      redirect: "follow",
    });
    clearTimeout(t);
    if (res.ok) {
      const data: any = await res.json();
      const exp = (data.events ?? []).find((e: any) => e.eventAction === "expiration");
      if (exp?.eventDate) expiresAt = new Date(exp.eventDate);
      const reg = (data.entities ?? []).find((e: any) => (e.roles ?? []).includes("registrar"));
      registrar = reg?.vcardArray?.[1]?.find((v: any) => v[0] === "fn")?.[3] ?? reg?.handle ?? null;
    } else if (res.status === 404) {
      error = "Domínio não registrado";
    } else {
      error = `RDAP respondeu ${res.status}`;
    }
  } catch (e: any) {
    error = "Não foi possível consultar o registro do domínio";
  }

  let status: DomainInfo["status"] = "unknown";
  if (!resolves) status = "unresolved";
  else if (expiresAt) {
    const days = (expiresAt.getTime() - Date.now()) / 86400000;
    status = days < 0 ? "expired" : days <= warningDays ? "expiring" : "ok";
  } else if (resolves) status = "ok";
  return { domain, resolves, expiresAt, registrar, status, error };
}
