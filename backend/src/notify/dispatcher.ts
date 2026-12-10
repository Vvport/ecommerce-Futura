import nodemailer from "nodemailer";
import { config } from "../config.js";
import { query } from "../db/index.js";
import { logger } from "../lib/logger.js";
import { ALERT_LABELS, getSettings, type AlertType } from "../lib/settings.js";

interface NotificationRow {
  id: number;
  type: AlertType;
  title: string;
  message: string;
  level: string;
  store_id: number | null;
  incident_id: number | null;
  attempts: number;
  discord_done: boolean;
  email_done: boolean;
}

const COLORS: Record<string, number> = { critical: 0xef4444, warning: 0xeab308, success: 0x22c55e, info: 0x3b82f6 };
const MAX_ATTEMPTS = 5;

let transporter: ReturnType<typeof nodemailer.createTransport> | null = null;
function mailer() {
  if (!config.SMTP_HOST) return null;
  transporter ??= nodemailer.createTransport({
    host: config.SMTP_HOST,
    port: config.SMTP_PORT,
    secure: config.SMTP_SECURE,
    auth: config.SMTP_USER ? { user: config.SMTP_USER, pass: config.SMTP_PASS } : undefined,
  });
  return transporter;
}

function link(n: NotificationRow) {
  if (n.incident_id) return `${config.PUBLIC_URL}/incidentes/${n.incident_id}`;
  if (n.store_id) return `${config.PUBLIC_URL}/lojas/${n.store_id}`;
  return config.PUBLIC_URL;
}

async function sendDiscord(items: NotificationRow[]) {
  if (!config.DISCORD_WEBHOOK_URL || !items.length) return;
  // Discord aceita até 10 "embeds" por mensagem: agrupamos vários alertas numa mensagem só
  for (let i = 0; i < items.length; i += 10) {
    const chunk = items.slice(i, i + 10);
    const body = {
      username: "Monitorly",
      content: chunk.length > 1 ? `**${chunk.length} alertas**` : undefined,
      embeds: chunk.map((n) => ({
        title: n.title.slice(0, 250),
        description: n.message.slice(0, 3500),
        url: link(n),
        color: COLORS[n.level] ?? COLORS.info,
        footer: { text: ALERT_LABELS[n.type] ?? n.type },
        timestamp: new Date().toISOString(),
      })),
    };
    const res = await fetch(config.DISCORD_WEBHOOK_URL, { method: "POST", headers: { "content-type": "application/json" }, body: JSON.stringify(body) });
    if (!res.ok) throw new Error(`Discord respondeu ${res.status}: ${(await res.text()).slice(0, 200)}`);
  }
}

function escapeHtml(s: string) {
  return s.replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]!);
}

async function sendEmails(items: NotificationRow[]) {
  const t = mailer();
  if (!t || !items.length) return;
  const subs = await query<{ email: string; name: string; type: string }>(
    `SELECT u.email, u.name, a.type FROM alert_subscriptions a JOIN users u ON u.id = a.user_id WHERE u.active`,
  );
  // agrupa: cada funcionário recebe UM e-mail com todos os alertas dele desta rodada
  const byEmail = new Map<string, NotificationRow[]>();
  for (const n of items) {
    for (const s of subs.filter((s) => s.type === n.type)) {
      const list = byEmail.get(s.email) ?? [];
      list.push(n);
      byEmail.set(s.email, list);
    }
  }
  for (const [email, list] of byEmail) {
    const subject = list.length === 1 ? `[Monitorly] ${list[0].title}` : `[Monitorly] ${list.length} alertas`;
    const html = `<div style="font-family:Arial,sans-serif;max-width:600px">
      <h2 style="color:#1d4ed8">Monitorly - Futura Sistemas</h2>
      ${list
        .map(
          (n) => `<div style="border-left:4px solid #${(COLORS[n.level] ?? COLORS.info).toString(16).padStart(6, "0")};padding:8px 12px;margin:12px 0;background:#f8fafc">
            <strong>${escapeHtml(n.title)}</strong><br/>
            <span style="white-space:pre-line">${escapeHtml(n.message)}</span><br/>
            <a href="${link(n)}">Abrir no painel</a></div>`,
        )
        .join("")}
    </div>`;
    const text = list.map((n) => `${n.title}\n${n.message}\n${link(n)}`).join("\n\n");
    await t.sendMail({ from: config.SMTP_FROM, to: email, subject, html, text });
  }
}

/** Processa a fila de notificações pendentes. */
export async function dispatchPending() {
  const pending = await query<NotificationRow>(
    `UPDATE notifications SET attempts = attempts + 1
     WHERE id IN (SELECT id FROM notifications WHERE status='pending' ORDER BY created_at LIMIT 50 FOR UPDATE SKIP LOCKED)
     RETURNING id, type, title, message, level, store_id, incident_id, attempts, discord_done, email_done`,
  );
  if (!pending.length) return;
  const s = await getSettings();
  const ids = pending.map((p) => p.id);

  if (!config.SMTP_HOST && !config.DISCORD_WEBHOOK_URL) {
    await query("UPDATE notifications SET status='skipped', last_error='Nenhum canal configurado (SMTP/Discord)' WHERE id = ANY($1)", [ids]);
    logger.warn({ count: ids.length }, "alertas ignorados: configure SMTP_HOST e/ou DISCORD_WEBHOOK_URL");
    return;
  }

  // cada canal é marcado separadamente, para não repetir no Discord se só o e-mail falhou
  const errors: string[] = [];
  const toDiscord = pending.filter((p) => !p.discord_done && s.discordTypes.includes(p.type));
  try {
    await sendDiscord(toDiscord);
    await query("UPDATE notifications SET discord_done=true WHERE id = ANY($1)", [ids]);
  } catch (e: any) {
    errors.push(`Discord: ${e.message}`);
  }
  try {
    await sendEmails(pending.filter((p) => !p.email_done));
    await query("UPDATE notifications SET email_done=true WHERE id = ANY($1)", [ids]);
  } catch (e: any) {
    errors.push(`E-mail: ${e.message}`);
  }

  if (!errors.length) {
    await query("UPDATE notifications SET status='sent', sent_at=now(), last_error=NULL WHERE id = ANY($1)", [ids]);
    logger.info({ count: ids.length }, "alertas enviados");
  } else {
    const err = errors.join(" | ").slice(0, 1000);
    logger.error({ err }, "falha ao enviar alertas");
    // tenta de novo na próxima rodada, até MAX_ATTEMPTS
    await query(
      "UPDATE notifications SET status = CASE WHEN attempts >= $2 THEN 'failed' ELSE 'pending' END, last_error=$3 WHERE id = ANY($1)",
      [ids, MAX_ATTEMPTS, err],
    );
  }
}

/** Envia uma mensagem de teste (usada na tela de configurações). */
export async function sendTest(channel: "email" | "discord", to?: string) {
  const n: NotificationRow = { id: 0, type: "recovered", title: "Teste do Monitorly", message: "Se você recebeu isto, as notificações estão funcionando.", level: "info", store_id: null, incident_id: null, attempts: 0, discord_done: false, email_done: false };
  if (channel === "discord") {
    if (!config.DISCORD_WEBHOOK_URL) throw new Error("DISCORD_WEBHOOK_URL não configurado no .env");
    await sendDiscord([n]);
  } else {
    const t = mailer();
    if (!t) throw new Error("SMTP_HOST não configurado no .env");
    if (!to) throw new Error("Informe o e-mail");
    await t.sendMail({ from: config.SMTP_FROM, to, subject: "[Monitorly] Teste", text: n.message });
  }
}
