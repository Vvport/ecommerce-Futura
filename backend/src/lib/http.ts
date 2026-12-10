import type { NextFunction, Request, Response } from "express";
import { ZodError, type ZodType } from "zod";
import { logger } from "./logger.js";

export class HttpError extends Error {
  constructor(public status: number, message: string) {
    super(message);
  }
}

export function parse<T>(schema: ZodType<T>, data: unknown): T {
  return schema.parse(data);
}

export function intParam(v: unknown): number {
  const n = Number(v);
  if (!Number.isInteger(n) || n <= 0) throw new HttpError(400, "ID inválido");
  return n;
}

export function errorHandler(err: any, req: Request, res: Response, _next: NextFunction) {
  if (err instanceof ZodError) {
    return res.status(400).json({ error: "Dados inválidos", details: err.issues.map((i) => `${i.path.join(".")}: ${i.message}`) });
  }
  if (err instanceof HttpError) return res.status(err.status).json({ error: err.message });
  if (err?.type === "entity.parse.failed") return res.status(400).json({ error: "JSON inválido" });
  logger.error({ err: err?.message, stack: err?.stack, path: req.path }, "erro na API");
  res.status(500).json({ error: "Erro interno" });
}
