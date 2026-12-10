import { z } from "zod";

const bool = z
  .string()
  .optional()
  .transform((v) => v === "true" || v === "1");

const schema = z.object({
  NODE_ENV: z.string().default("development"),
  PORT: z.coerce.number().default(4000),
  DATABASE_URL: z.string().default("postgres://monitorly:monitorly@localhost:5432/monitorly"),
  JWT_SECRET: z.string().min(16, "JWT_SECRET precisa ter pelo menos 16 caracteres").default("dev-secret-troque-isto-em-producao"),
  COOKIE_SECURE: bool,
  CORS_ORIGIN: z.string().optional(),
  ADMIN_NAME: z.string().default("Administrador"),
  ADMIN_EMAIL: z.string().default("admin@futurasistemas.com.br"),
  ADMIN_PASSWORD: z.string().default("admin123"),

  // Fonte de clientes: "mock" (dados fictícios) ou "http" (API do sistema interno)
  CLIENT_SOURCE: z.enum(["mock", "http"]).default("mock"),
  CLIENT_SOURCE_URL: z.string().optional(),
  CLIENT_SOURCE_TOKEN: z.string().optional(),
  CLIENT_SYNC_MINUTES: z.coerce.number().default(30),
  DEMO_HISTORY: bool,

  // Monitoramento
  WORKER_CONCURRENCY: z.coerce.number().default(10),
  CHECK_RETENTION_DAYS: z.coerce.number().default(90),
  ALLOW_PRIVATE_TARGETS: bool, // NUNCA ligar em produção, só para testes locais

  // Notificações
  SMTP_HOST: z.string().optional(),
  SMTP_PORT: z.coerce.number().default(587),
  SMTP_SECURE: bool,
  SMTP_USER: z.string().optional(),
  SMTP_PASS: z.string().optional(),
  SMTP_FROM: z.string().default("Monitorly <monitorly@futurasistemas.com.br>"),
  DISCORD_WEBHOOK_URL: z.string().optional(),
  PUBLIC_URL: z.string().default("http://localhost:8080"),

  LOG_LEVEL: z.string().default("info"),
});

const parsed = schema.safeParse(process.env);
if (!parsed.success) {
  console.error("Configuração inválida:", parsed.error.issues);
  process.exit(1);
}

export const config = parsed.data;
export const isProd = config.NODE_ENV === "production";

if (isProd && config.JWT_SECRET.startsWith("dev-secret")) {
  console.error("Defina JWT_SECRET no .env antes de rodar em produção.");
  process.exit(1);
}
