import PDFDocument from "pdfkit";
import { ERROR_LABELS } from "../monitor/classify.js";
import { formatDuration } from "../lib/time.js";

const BLUE = "#1d4ed8";
const GRAY = "#475569";
const STATUS_PT: Record<string, string> = { aberto: "Aberto", em_atendimento: "Em atendimento", aguardando_terceiros: "Aguardando terceiros", resolvido: "Resolvido" };
const fmtDate = (d: Date | string | null) => (d ? new Date(d).toLocaleString("pt-BR", { timeZone: "America/Sao_Paulo" }) : "-");
const fmtDay = (d: Date | string) => new Date(d).toLocaleDateString("pt-BR", { timeZone: "America/Sao_Paulo" });
const pct = (v: number | null) => (v == null ? "-" : `${Number(v).toFixed(2).replace(".", ",")}%`);
const ms = (v: number | null) => (v == null ? "-" : `${v} ms`);

/** Relatório individual do cliente: indicadores de desempenho/disponibilidade + resumo dos incidentes. */
export function clientReportPdf(client: any, report: any, generatedBy: string) {
  const doc = new PDFDocument({ size: "A4", margin: 40, info: { Title: `Relatório - ${client.name}`, Author: "Monitorly - Futura Sistemas" } });
  const W = doc.page.width - 80;

  // Cabeçalho
  doc.rect(0, 0, doc.page.width, 70).fill("#0b1220");
  doc.fillColor("#ffffff").fontSize(18).font("Helvetica-Bold").text("Monitorly", 40, 22);
  doc.fontSize(9).font("Helvetica").fillColor("#93c5fd").text("Futura Sistemas · Relatório de monitoramento", 40, 44);
  doc.fillColor("#000");
  doc.moveDown(3);

  doc.y = 90;
  doc.fontSize(16).font("Helvetica-Bold").fillColor("#0f172a").text(client.name);
  doc.fontSize(9).font("Helvetica").fillColor(GRAY)
    .text(`ID do cadastro: ${client.external_id}   ·   Código interno: ${client.internal_code ?? "-"}   ·   Contato: ${client.email ?? "-"} ${client.phone ?? ""}`)
    .text(`Período: ${fmtDay(report.from)} a ${fmtDay(report.to)}   ·   Gerado em ${fmtDate(new Date())} por ${generatedBy}`);
  doc.moveDown(1);

  // Cartões de indicadores
  const t = report.totals;
  const cards = [
    ["Disponibilidade", pct(t.uptime_pct)],
    ["Tempo médio", ms(t.avg_ms)],
    ["Maior tempo", ms(t.max_ms)],
    ["Incidentes", String(t.incidents)],
    ["Tempo fora do ar", formatDuration(t.downtime_seconds)],
  ];
  const cw = W / cards.length;
  const cy = doc.y;
  cards.forEach(([label, value], i) => {
    const x = 40 + i * cw;
    doc.roundedRect(x + 2, cy, cw - 4, 52, 6).fill("#eff6ff");
    doc.fillColor(GRAY).fontSize(8).font("Helvetica").text(label, x + 10, cy + 10, { width: cw - 20 });
    doc.fillColor(BLUE).fontSize(14).font("Helvetica-Bold").text(value, x + 10, cy + 24, { width: cw - 20 });
  });
  doc.y = cy + 68;

  // Tabela por loja
  const section = (title: string) => {
    if (doc.y > doc.page.height - 120) doc.addPage();
    doc.x = 40;
    doc.fillColor("#0f172a").fontSize(12).font("Helvetica-Bold").text(title);
    doc.moveDown(0.4);
  };
  const table = (headers: string[], widths: number[], rows: string[][]) => {
    const drawRow = (cells: string[], header = false) => {
      const h = Math.max(...cells.map((c, i) => doc.heightOfString(c, { width: widths[i] - 8 }))) + 8;
      if (doc.y + h > doc.page.height - 50) doc.addPage();
      const y = doc.y;
      if (header) doc.rect(40, y, W, h).fill("#1e293b");
      let x = 40;
      cells.forEach((c, i) => {
        doc.fillColor(header ? "#fff" : "#1e293b").font(header ? "Helvetica-Bold" : "Helvetica").fontSize(8).text(c, x + 4, y + 4, { width: widths[i] - 8 });
        x += widths[i];
      });
      doc.moveTo(40, y + h).lineTo(40 + W, y + h).strokeColor("#e2e8f0").lineWidth(0.5).stroke();
      doc.y = y + h;
    };
    doc.fontSize(8);
    drawRow(headers, true);
    if (!rows.length) drawRow(["Nenhum registro no período", ...headers.slice(1).map(() => "")]);
    rows.forEach((r) => drawRow(r));
    doc.moveDown(1);
  };

  section("Desempenho por loja");
  const fw = (p: number[]) => p.map((v) => (v / 100) * W);
  table(
    ["Loja", "Status atual", "Disponib.", "Tempo médio", "Maior tempo", "Incidentes", "Fora do ar"],
    fw([30, 12, 11, 12, 12, 10, 13]),
    report.stores.map((s: any) => [
      `${s.store_name}\n${s.url}`,
      { online: "Online", unstable: "Instável", offline: "Offline", unknown: "-" }[s.status as string] ?? s.status,
      pct(s.uptime_pct),
      ms(s.avg_ms),
      ms(s.max_ms),
      String(s.incidents),
      formatDuration(s.downtime_seconds),
    ]),
  );

  section(`Resumo dos incidentes (${report.incidents.length})`);
  table(
    ["#", "Loja", "Início", "Tipo", "HTTP", "Duração", "Status"],
    fw([6, 24, 18, 18, 7, 12, 15]),
    report.incidents.slice(0, 300).map((i: any) => [
      String(i.id),
      i.store_name,
      fmtDate(i.started_at),
      ERROR_LABELS[i.type] ?? i.type,
      i.http_code ? String(i.http_code) : "-",
      formatDuration(i.current_duration) + (i.recovered_at ? "" : " (em andamento)"),
      STATUS_PT[i.status] ?? i.status,
    ]),
  );

  doc.fontSize(7).fillColor(GRAY).font("Helvetica")
    .text("Disponibilidade = percentual de verificações em que a loja respondeu (online ou instável). Tempo fora do ar = soma dos incidentes críticos no período.", 40, doc.y, { width: W });
  doc.end();
  return doc;
}
