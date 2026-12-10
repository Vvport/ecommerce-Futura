import { Router } from "express";
import { z } from "zod";
import { one, query } from "../db/index.js";
import { audit } from "../lib/audit.js";
import { HttpError, intParam } from "../lib/http.js";
import { series, storeStats } from "../lib/stats.js";
import { parseRange } from "../lib/time.js";
import { clientReportPdf } from "../reports/pdf.js";

export const reportsRouter = Router();

const filterSchema = z.object({
  clientId: z.coerce.number().int().optional(),
  storeId: z.coerce.number().int().optional(),
  from: z.coerce.date().optional(),
  to: z.coerce.date().optional(),
  type: z.string().max(50).optional(),
});

function period(f: { from?: Date; to?: Date }) {
  const to = f.to ?? new Date();
  const from = f.from ?? new Date(to.getTime() - 30 * 86400000);
  if (from > to) throw new HttpError(400, "Data inicial maior que a final");
  // "to" vindo só com a data (aaaa-mm-dd) vai até o fim do dia
  if (to.getUTCHours() === 0 && to.getUTCMinutes() === 0) to.setTime(to.getTime() + 86400000 - 1);
  return { from, to };
}

export async function buildReport(f: z.infer<typeof filterSchema>) {
  const { from, to } = period(f);
  const stats = await storeStats({ from, to, clientId: f.clientId, storeId: f.storeId });
  const incidents = await query(
    `SELECT i.*, s.name AS store_name, c.name AS client_name,
       COALESCE(i.duration_seconds, EXTRACT(EPOCH FROM now() - i.started_at)::int) AS current_duration
     FROM incidents i JOIN stores s ON s.id=i.store_id JOIN clients c ON c.id=i.client_id
     WHERE i.started_at BETWEEN $1 AND $2 AND ($3::int IS NULL OR i.client_id=$3) AND ($4::int IS NULL OR i.store_id=$4)
       AND ($5::text IS NULL OR i.type=$5 OR ($5='offline' AND i.severity='critical'))
     ORDER BY i.started_at DESC LIMIT 1000`,
    [from, to, f.clientId ?? null, f.storeId ?? null, f.type || null],
  );
  const totals = stats.reduce(
    (a, s) => {
      a.checks += s.total_checks;
      a.offline += s.offline_checks;
      a.incidents += s.incidents;
      a.downtime += s.downtime_seconds;
      if (s.max_ms != null) a.max = Math.max(a.max, s.max_ms);
      if (s.avg_ms != null) {
        a.avgSum += s.avg_ms * (s.total_checks - s.offline_checks);
        a.avgN += s.total_checks - s.offline_checks;
      }
      return a;
    },
    { checks: 0, offline: 0, incidents: 0, downtime: 0, max: 0, avgSum: 0, avgN: 0 },
  );
  return {
    from,
    to,
    stores: stats,
    incidents,
    totals: {
      checks: totals.checks,
      uptime_pct: totals.checks ? Math.round((10000 * (totals.checks - totals.offline)) / totals.checks) / 100 : null,
      avg_ms: totals.avgN ? Math.round(totals.avgSum / totals.avgN) : null,
      max_ms: totals.max || null,
      incidents: totals.incidents,
      downtime_seconds: totals.downtime,
    },
  };
}

reportsRouter.get("/summary", async (req, res) => {
  res.json(await buildReport(filterSchema.parse(req.query)));
});

reportsRouter.get("/series", async (req, res) => {
  const r = parseRange(req.query.range);
  const f = filterSchema.pick({ clientId: true, storeId: true }).parse(req.query);
  res.json(await series({ hours: r.hours, bucket: r.bucket, clientId: f.clientId, storeId: f.storeId }));
});

reportsRouter.get("/client/:id/pdf", async (req, res) => {
  const id = intParam(req.params.id);
  const client = await one("SELECT * FROM clients WHERE id=$1", [id]);
  if (!client) throw new HttpError(404, "Cliente não encontrado");
  const f = filterSchema.parse({ ...req.query, clientId: id });
  const report = await buildReport(f);
  await audit(req, "gerou_relatorio_pdf", "client", id, { from: report.from, to: report.to });
  res.setHeader("content-type", "application/pdf");
  const safe = client.name.normalize("NFD").replace(/[^\w]+/g, "-").toLowerCase();
  res.setHeader("content-disposition", `attachment; filename="relatorio-${safe}.pdf"`);
  clientReportPdf(client, report, req.user!.name).pipe(res);
});
