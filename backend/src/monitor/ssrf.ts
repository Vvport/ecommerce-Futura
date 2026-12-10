import dns from "node:dns";
import net from "node:net";
import ipaddr from "ipaddr.js";
import { config } from "../config.js";

/**
 * Proteção contra SSRF: o monitor só pode acessar endereços públicos da internet.
 * Bloqueia localhost, redes internas (10.x, 192.168.x, 172.16-31.x), link-local
 * (169.254.x, onde ficam metadados de nuvem), multicast, etc.
 * A checagem é feita no IP já resolvido (e o mesmo IP é usado na conexão),
 * o que impede o truque de "DNS rebinding".
 */
export class SsrfError extends Error {
  code = "SSRF_BLOCKED";
}

export function isPublicIp(ip: string): boolean {
  if (!ipaddr.isValid(ip)) return false;
  let addr = ipaddr.parse(ip);
  if (addr.kind() === "ipv6" && (addr as ipaddr.IPv6).isIPv4MappedAddress()) {
    addr = (addr as ipaddr.IPv6).toIPv4Address();
  }
  return addr.range() === "unicast";
}

export function validateTargetUrl(raw: string): URL {
  let url: URL;
  try {
    url = new URL(raw);
  } catch {
    throw new Error("URL inválida");
  }
  if (url.protocol !== "http:" && url.protocol !== "https:") throw new Error("Apenas http e https são permitidos");
  if (url.username || url.password) throw new Error("A URL não pode conter usuário/senha");
  const port = url.port ? Number(url.port) : null;
  if (port !== null && !config.ALLOW_PRIVATE_TARGETS && ![80, 443, 8080, 8443].includes(port)) throw new Error("Porta não permitida (use 80, 443, 8080 ou 8443)");
  const host = url.hostname.replace(/^\[|\]$/g, "");
  if (!host) throw new Error("URL sem domínio");
  if (net.isIP(host) && !config.ALLOW_PRIVATE_TARGETS && !isPublicIp(host)) throw new SsrfError("Endereço interno não permitido");
  if (/^(localhost|.*\.local|.*\.internal|.*\.localhost)$/i.test(host) && !config.ALLOW_PRIVATE_TARGETS) {
    throw new SsrfError("Endereço interno não permitido");
  }
  return url;
}

/** Resolve o host e garante que todos os IPs são públicos. Retorna o IP escolhido. */
export async function resolvePublic(host: string): Promise<{ address: string; family: number }> {
  const clean = host.replace(/^\[|\]$/g, "");
  const results = net.isIP(clean)
    ? [{ address: clean, family: net.isIP(clean) }]
    : await dns.promises.lookup(clean, { all: true, verbatim: true });
  if (!results.length) throw Object.assign(new Error("Domínio não resolve"), { code: "ENOTFOUND" });
  if (!config.ALLOW_PRIVATE_TARGETS) {
    for (const r of results) {
      if (!isPublicIp(r.address)) throw new SsrfError(`Domínio aponta para endereço interno (${r.address})`);
    }
  }
  return results[0];
}

/** Função "lookup" para http/https/tls que devolve sempre o IP já validado. */
export function pinnedLookup(address: string, family: number) {
  return (_host: string, opts: any, cb: any) => {
    if (opts && opts.all) cb(null, [{ address, family }]);
    else cb(null, address, family);
  };
}
