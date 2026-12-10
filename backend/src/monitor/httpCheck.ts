import http from "node:http";
import https from "node:https";
import { pinnedLookup, resolvePublic, validateTargetUrl } from "./ssrf.js";

export type ErrorType =
  | "timeout"
  | "dns"
  | "connection"
  | "ssl"
  | "http_4xx"
  | "http_5xx"
  | "too_many_redirects"
  | "unexpected_redirect"
  | "blocked"
  | "slow"
  | "intermittent"
  | "unknown";

export interface HttpResult {
  ok: boolean; // recebeu resposta HTTP (qualquer código)
  httpCode: number | null;
  responseMs: number | null;
  finalUrl: string;
  redirects: string[];
  errorType: ErrorType | null;
  errorMessage: string | null;
}

const MAX_REDIRECTS = 5;
const MAX_BODY_BYTES = 2 * 1024 * 1024;
const USER_AGENT = "Monitorly/1.0 (+https://www.futurasistemas.com.br)";

function mapError(err: any): { type: ErrorType; message: string } {
  const code: string = err?.code ?? "";
  if (code === "SSRF_BLOCKED") return { type: "blocked", message: err.message };
  if (code === "ETIMEDOUT" || code === "TIMEOUT") return { type: "timeout", message: "Tempo limite excedido (timeout)" };
  if (code === "ENOTFOUND" || code === "EAI_AGAIN" || code === "ENODATA") return { type: "dns", message: "Domínio não encontrado (falha de DNS)" };
  if (code.startsWith("ERR_TLS") || code.includes("CERT") || code.startsWith("UNABLE_TO") || code === "DEPTH_ZERO_SELF_SIGNED_CERT" || code === "SELF_SIGNED_CERT_IN_CHAIN" || code === "ERR_SSL_WRONG_VERSION_NUMBER")
    return { type: "ssl", message: `Erro de certificado SSL (${code})` };
  if (["ECONNREFUSED", "ECONNRESET", "EHOSTUNREACH", "ENETUNREACH", "EPIPE", "ECONNABORTED"].includes(code))
    return { type: "connection", message: `Falha de conexão (${code})` };
  return { type: "unknown", message: err?.message ?? String(err) };
}

function singleRequest(url: URL, address: string, family: number, timeoutMs: number, deadline: number) {
  return new Promise<{ status: number; location?: string }>((resolve, reject) => {
    const lib = url.protocol === "https:" ? https : http;
    const remaining = Math.max(1000, deadline - Date.now());
    const req = lib.request(
      url,
      {
        method: "GET",
        lookup: pinnedLookup(address, family) as any,
        headers: { "user-agent": USER_AGENT, accept: "text/html,*/*", "accept-encoding": "identity" },
        timeout: Math.min(timeoutMs, remaining),
        rejectUnauthorized: true,
        servername: url.hostname,
        agent: false,
      },
      (res) => {
        let bytes = 0;
        res.on("data", (chunk: Buffer) => {
          bytes += chunk.length;
          if (bytes > MAX_BODY_BYTES) res.destroy();
        });
        const done = () => resolve({ status: res.statusCode ?? 0, location: res.headers.location });
        res.on("end", done);
        res.on("close", done);
        res.on("error", done);
      },
    );
    const timer = setTimeout(() => req.destroy(Object.assign(new Error("timeout"), { code: "TIMEOUT" })), remaining);
    req.on("timeout", () => req.destroy(Object.assign(new Error("timeout"), { code: "TIMEOUT" })));
    req.on("error", (e) => {
      clearTimeout(timer);
      reject(e);
    });
    req.on("close", () => clearTimeout(timer));
    req.end();
  });
}

/** Faz a requisição seguindo redirecionamentos manualmente (cada salto é validado contra SSRF). */
export async function httpCheck(rawUrl: string, timeoutMs: number): Promise<HttpResult> {
  const redirects: string[] = [];
  const started = Date.now();
  const deadline = started + timeoutMs;
  let current: URL;
  try {
    current = validateTargetUrl(rawUrl);
  } catch (e: any) {
    return { ok: false, httpCode: null, responseMs: null, finalUrl: rawUrl, redirects, errorType: "blocked", errorMessage: e.message };
  }

  try {
    for (let hop = 0; hop <= MAX_REDIRECTS; hop++) {
      const { address, family } = await resolvePublic(current.hostname);
      const res = await singleRequest(current, address, family, timeoutMs, deadline);
      if (res.status >= 300 && res.status < 400 && res.location) {
        if (hop === MAX_REDIRECTS) {
          return { ok: false, httpCode: res.status, responseMs: Date.now() - started, finalUrl: current.href, redirects, errorType: "too_many_redirects", errorMessage: "Redirecionamentos demais" };
        }
        const next = validateTargetUrl(new URL(res.location, current).href);
        redirects.push(next.href);
        current = next;
        continue;
      }
      const ms = Date.now() - started;
      let errorType: ErrorType | null = null;
      let errorMessage: string | null = null;
      if (res.status >= 500) {
        errorType = "http_5xx";
        errorMessage = `Servidor respondeu com erro ${res.status}`;
      } else if (res.status >= 400) {
        errorType = "http_4xx";
        errorMessage = `Página respondeu com erro ${res.status}`;
      }
      return { ok: true, httpCode: res.status, responseMs: ms, finalUrl: current.href, redirects, errorType, errorMessage };
    }
  } catch (e: any) {
    const m = mapError(e);
    return { ok: false, httpCode: null, responseMs: m.type === "timeout" ? Date.now() - started : null, finalUrl: current.href, redirects, errorType: m.type, errorMessage: m.message };
  }
  return { ok: false, httpCode: null, responseMs: null, finalUrl: current.href, redirects, errorType: "unknown", errorMessage: "Erro desconhecido" };
}
