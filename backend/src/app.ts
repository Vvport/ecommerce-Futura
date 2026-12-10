import cookieParser from "cookie-parser";
import express from "express";
import rateLimit from "express-rate-limit";
import helmet from "helmet";
import { adminOnly, requireAuth } from "./auth/index.js";
import { query } from "./db/index.js";
import { errorHandler } from "./lib/http.js";
import { adminRouter } from "./routes/admin.js";
import { authRouter } from "./routes/auth.js";
import { clientsRouter } from "./routes/clients.js";
import { dashboardRouter } from "./routes/dashboard.js";
import { incidentsRouter } from "./routes/incidents.js";
import { reportsRouter } from "./routes/reports.js";
import { storesRouter } from "./routes/stores.js";

export function createApp() {
  const app = express();
  app.set("trust proxy", 1); // atrás do nginx
  app.disable("x-powered-by");
  app.use(helmet());
  app.use(express.json({ limit: "200kb" }));
  app.use(cookieParser());

  // Proteção extra contra CSRF: requisições que alteram dados precisam ser JSON
  app.use((req, res, next) => {
    if (["POST", "PUT", "PATCH", "DELETE"].includes(req.method) && req.headers["content-type"]?.split(";")[0] !== "application/json") {
      return res.status(415).json({ error: "Use application/json" });
    }
    next();
  });

  app.use("/api", rateLimit({ windowMs: 60_000, limit: 600, standardHeaders: true, legacyHeaders: false, message: { error: "Muitas requisições" } }));

  app.get("/api/health", async (_req, res) => {
    await query("SELECT 1");
    res.json({ ok: true });
  });

  app.use("/api/auth", authRouter);
  app.use("/api", requireAuth);
  app.use("/api/dashboard", dashboardRouter);
  app.use("/api/clients", clientsRouter);
  app.use("/api/stores", storesRouter);
  app.use("/api/incidents", incidentsRouter);
  app.use("/api/reports", reportsRouter);
  app.get("/api/team", async (_req, res) => {
    res.json(await query("SELECT id, name, role FROM users WHERE active ORDER BY name"));
  });
  app.use("/api/admin", adminOnly, adminRouter);

  app.use("/api", (_req, res) => res.status(404).json({ error: "Rota não encontrada" }));
  app.use(errorHandler);
  return app;
}
