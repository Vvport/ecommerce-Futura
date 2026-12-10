import tls from "node:tls";
import { pinnedLookup, resolvePublic } from "./ssrf.js";

export interface SslInfo {
  validFrom: Date | null;
  validTo: Date | null;
  issuer: string | null;
  subject: string | null;
  error: string | null;
}

export async function checkSsl(hostname: string, port = 443, timeoutMs = 10000): Promise<SslInfo> {
  try {
    const { address, family } = await resolvePublic(hostname);
    return await new Promise<SslInfo>((resolve) => {
      const socket = tls.connect({
        host: hostname,
        port,
        servername: hostname,
        lookup: pinnedLookup(address, family) as any,
        rejectUnauthorized: false, // queremos ler o certificado mesmo se for inválido
        timeout: timeoutMs,
      });
      socket.once("secureConnect", () => {
        const cert = socket.getPeerCertificate();
        const authErr = socket.authorizationError ? String(socket.authorizationError) : null;
        socket.end();
        if (!cert || !cert.valid_to) return resolve({ validFrom: null, validTo: null, issuer: null, subject: null, error: "Certificado não encontrado" });
        resolve({
          validFrom: new Date(cert.valid_from),
          validTo: new Date(cert.valid_to),
          issuer: (cert.issuer as any)?.O ?? (cert.issuer as any)?.CN ?? null,
          subject: (cert.subject as any)?.CN ?? null,
          error: authErr ? `Certificado inválido: ${authErr}` : null,
        });
      });
      socket.once("timeout", () => {
        socket.destroy();
        resolve({ validFrom: null, validTo: null, issuer: null, subject: null, error: "Timeout ao verificar SSL" });
      });
      socket.once("error", (e: any) => resolve({ validFrom: null, validTo: null, issuer: null, subject: null, error: `Falha ao verificar SSL: ${e.code ?? e.message}` }));
    });
  } catch (e: any) {
    return { validFrom: null, validTo: null, issuer: null, subject: null, error: e.message };
  }
}
