/**
 * PONTO DE INTEGRAÇÃO COM O SISTEMA INTERNO DA EMPRESA
 *
 * Hoje usamos dados fictícios (MockClientSource, arquivo seed/clients.json).
 * Quando os programadores definirem como expor os clientes, basta:
 *   - usar a HttpClientSource (CLIENT_SOURCE=http + CLIENT_SOURCE_URL), se o sistema
 *     interno tiver uma API que devolva JSON neste formato; ou
 *   - criar outra classe que implemente ClientSource (ex.: lendo direto do banco deles)
 *     e registrar em getClientSource().
 * O resto do Monitorly não precisa mudar.
 */
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { z } from "zod";
import { config } from "../config.js";

const storeSchema = z.object({
  externalId: z.string(),
  name: z.string(),
  url: z.string(),
  intervalMinutes: z.union([z.literal(1), z.literal(3), z.literal(5), z.literal(10)]).optional(),
  slowThresholdMs: z.number().int().positive().optional(),
});

export const externalClientSchema = z.object({
  externalId: z.string(), // ID do cadastro do cliente no sistema interno
  internalCode: z.string().nullish(), // identificador interno
  name: z.string(),
  email: z.string().nullish(),
  phone: z.string().nullish(),
  status: z.string().default("ativo"),
  notes: z.string().nullish(),
  stores: z.array(storeSchema).default([]),
});
export type ExternalClient = z.infer<typeof externalClientSchema>;

export interface ClientSource {
  name: string;
  fetchClients(): Promise<ExternalClient[]>;
}

class MockClientSource implements ClientSource {
  name = "dados fictícios (seed/clients.json)";
  async fetchClients() {
    const here = path.dirname(fileURLToPath(import.meta.url));
    const candidates = [path.join(here, "../../seed/clients.json"), path.join(here, "../seed/clients.json")];
    const file = candidates.find((f) => fs.existsSync(f));
    if (!file) throw new Error("seed/clients.json não encontrado");
    return z.array(externalClientSchema).parse(JSON.parse(fs.readFileSync(file, "utf8")));
  }
}

class HttpClientSource implements ClientSource {
  name = "API do sistema interno";
  async fetchClients() {
    if (!config.CLIENT_SOURCE_URL) throw new Error("CLIENT_SOURCE_URL não configurado");
    const res = await fetch(config.CLIENT_SOURCE_URL, {
      headers: config.CLIENT_SOURCE_TOKEN ? { authorization: `Bearer ${config.CLIENT_SOURCE_TOKEN}` } : {},
      signal: AbortSignal.timeout(30000),
    });
    if (!res.ok) throw new Error(`Sistema interno respondeu ${res.status}`);
    return z.array(externalClientSchema).parse(await res.json());
  }
}

export function getClientSource(): ClientSource {
  return config.CLIENT_SOURCE === "http" ? new HttpClientSource() : new MockClientSource();
}
