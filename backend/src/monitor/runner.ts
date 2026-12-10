import { one, query, tx } from "../db/index.js";
import { logger } from "../lib/logger.js";
import { getSettings } from "../lib/settings.js";
import { formatDuration } from "../lib/time.js";
import { enqueueAlert } from "../notify/enqueue.js";
import { classify, ERROR_LABELS, isFailure, type Classification } from "./classify.js";
import { checkDomain } from "./domain.js";
import { httpCheck, type HttpResult } from "./httpCheck.js";
import { checkSsl } from "./ssl.js";

export interface StoreRow {
  id: number;
  client_id: number;
  name: string;
  url: string;
  status: string;
  timeout_ms: number;
  slow_threshold_ms: number;
  client_name?: string;
}

const STATUS_PT: Record<string, string> = { online: "Online", unstable: "Instável", offline: "Offline", unknown: "Desconhecido" };

const sleep = (ms: number) => new Promise((r) => setTimeout(r, ms));

/** Executa a verificação de uma loja, com novas tentativas antes de confirmar falha. */
export async function runCheck(store: StoreRow) {
  const s = await getSettings();
  const attempts: HttpResult[] = [];
  for (let i = 0; i <= s.retries; i++) {
    const r = await httpCheck(store.url, store.timeout_ms);
    attempts.push(r);
    if (!isFailure(r) || r.errorType === "blocked") break;
    if (i < s.retries) await sleep(s.retryDelaySeconds * 1000);
  }
  const last = attempts[attempts.length - 1];
  const c = classify(attempts, store.url, store.slow_threshold_ms);
  await saveResult(store, c, last, attempts.length);
  return { classification: c, result: last, attempts: attempts.length };
}

async function addEvent(storeId: number, clientId: number, type: string, level: string, message: string) {
  await query("INSERT INTO events(store_id, client_id, type, level, message) VALUES ($1,$2,$3,$4,$5)", [storeId, clientId, type, level, message]);
}

async function saveResult(store: StoreRow, c: Classification, r: HttpResult, attempts: number) {
  const s = await getSettings();
  const clientName = store.client_name ?? (await one("SELECT name FROM clients WHERE id=$1", [store.client_id]))?.name ?? "";
  const label = `${store.name} (${clientName})`;
  const prev = store.status;

  await query(
    `INSERT INTO checks(store_id, status, http_code, response_ms, error_type, error_message, final_url, attempts)
     VALUES ($1,$2,$3,$4,$5,$6,$7,$8)`,
    [store.id, c.status, r.httpCode, r.responseMs, c.errorType, c.status === "online" ? null : c.reason, r.finalUrl, attempts],
  );
  await query(
    `UPDATE stores SET status=$2, status_reason=$3, last_check_at=now(), last_response_ms=$4, last_http_code=$5,
       status_changed_at = CASE WHEN status <> $2 THEN now() ELSE status_changed_at END
     WHERE id=$1`,
    [store.id, c.status, c.reason, r.responseMs, r.httpCode],
  );

  const open = await one("SELECT * FROM incidents WHERE store_id=$1 AND recovered_at IS NULL", [store.id]);

  // ---- Voltou ao normal
  if (c.status === "online") {
    if (open) {
      const inc = await tx(async (db) => {
        const { rows } = await db.query(
          `UPDATE incidents SET recovered_at=now(), last_seen_at=now(),
             duration_seconds = EXTRACT(EPOCH FROM now() - started_at)::int,
             status = CASE WHEN status IN ('aberto') THEN 'resolvido' ELSE status END,
             resolved_at = CASE WHEN status IN ('aberto') THEN now() ELSE resolved_at END
           WHERE id=$1 RETURNING *`,
          [open.id],
        );
        await db.query("INSERT INTO incident_updates(incident_id, kind, message) VALUES ($1,'system',$2)", [
          open.id,
          `Loja voltou a funcionar. Duração total: ${formatDuration(rows[0].duration_seconds)}.`,
        ]);
        return rows[0];
      });
      await addEvent(store.id, store.client_id, "recovered", "success", `${label} voltou a funcionar após ${formatDuration(inc.duration_seconds)}`);
      if (open.severity === "critical" || prev === "offline") {
        await enqueueAlert({
          type: "recovered",
          storeId: store.id,
          incidentId: open.id,
          level: "success",
          title: `✅ ${store.name} voltou a funcionar`,
          message: `${label} está online novamente.\nURL: ${store.url}\nFicou fora por ${formatDuration(inc.duration_seconds)}.\nTempo de resposta: ${r.responseMs} ms`,
          dedupeKey: `recovered:${open.id}`,
          cooldownMinutes: 100000,
        });
      }
    } else if (prev !== "online" && prev !== "unknown") {
      await addEvent(store.id, store.client_id, "recovered", "success", `${label} voltou ao normal`);
    }
    return;
  }

  // ---- Problema (instável ou offline)
  const errLabel = ERROR_LABELS[c.errorType ?? "unknown"] ?? "Falha";
  const severity = c.status === "offline" ? "critical" : "warning";
  let incidentId: number;
  let isNewIncident = false;
  let escalated = false;

  if (!open) {
    const inc = await tx(async (db) => {
      const { rows } = await db.query(
        `INSERT INTO incidents(store_id, client_id, type, severity, title, http_code, response_ms)
         VALUES ($1,$2,$3,$4,$5,$6,$7) RETURNING *`,
        [store.id, store.client_id, c.errorType ?? "unknown", severity, `${errLabel} em ${store.name}`, r.httpCode, r.responseMs],
      );
      await db.query("INSERT INTO incident_updates(incident_id, kind, message) VALUES ($1,'system',$2)", [rows[0].id, `Incidente aberto automaticamente: ${c.reason}`]);
      return rows[0];
    });
    incidentId = inc.id;
    isNewIncident = true;
  } else {
    incidentId = open.id;
    escalated = open.severity === "warning" && severity === "critical";
    await query(
      `UPDATE incidents SET last_seen_at=now(), failure_count=failure_count+1, http_code=COALESCE($2,http_code), response_ms=COALESCE($3,response_ms)
         ${escalated ? ", severity='critical', type=$4, title=$5" : ""}
       WHERE id=$1`,
      escalated ? [open.id, r.httpCode, r.responseMs, c.errorType, `${errLabel} em ${store.name}`] : [open.id, r.httpCode, r.responseMs],
    );
    if (escalated || prev !== c.status) {
      await query("INSERT INTO incident_updates(incident_id, kind, message) VALUES ($1,'system',$2)", [
        open.id,
        `Status mudou de ${STATUS_PT[prev] ?? prev} para ${STATUS_PT[c.status]}: ${c.reason}`,
      ]);
    }
  }

  if (prev !== c.status) {
    await addEvent(store.id, store.client_id, c.errorType ?? c.status, severity, `${label}: ${c.reason}`);
  }

  if (c.status === "offline" && (isNewIncident || escalated || prev !== "offline")) {
    await enqueueAlert({
      type: "offline",
      storeId: store.id,
      incidentId,
      level: "critical",
      title: `🔴 ${store.name} está OFFLINE`,
      message: `${label} ficou indisponível.\nURL: ${store.url}\nMotivo: ${c.reason}${r.httpCode ? `\nCódigo HTTP: ${r.httpCode}` : ""}`,
      dedupeKey: `offline:${incidentId}`,
      cooldownMinutes: 100000,
    });
    await enqueueAlert({
      type: "critical_incident",
      storeId: store.id,
      incidentId,
      level: "critical",
      title: `🚨 Incidente crítico #${incidentId}: ${store.name}`,
      message: `Incidente crítico aberto para ${label}.\n${c.reason}`,
      dedupeKey: `critical:${incidentId}`,
      cooldownMinutes: 100000,
    });
  }
  if (c.errorType === "slow") {
    await enqueueAlert({
      type: "slow",
      storeId: store.id,
      incidentId,
      level: "warning",
      title: `🟡 Lentidão em ${store.name}`,
      message: `${label} está lenta.\n${c.reason}\nURL: ${store.url}`,
      dedupeKey: `slow:${store.id}`,
    });
  }

  // Falhas recorrentes: muitos incidentes na mesma loja em 24h
  if (isNewIncident) {
    const cnt = await one<{ n: number }>("SELECT count(*)::int AS n FROM incidents WHERE store_id=$1 AND started_at > now() - interval '24 hours'", [store.id]);
    if (cnt && cnt.n >= s.recurringThreshold) {
      await addEvent(store.id, store.client_id, "recurring", "warning", `${label}: ${cnt.n} incidentes nas últimas 24h`);
      await enqueueAlert({
        type: "recurring_failures",
        storeId: store.id,
        level: "warning",
        title: `🔁 Falhas recorrentes em ${store.name}`,
        message: `${label} teve ${cnt.n} incidentes nas últimas 24 horas. Vale investigar a causa.`,
        dedupeKey: `recurring:${store.id}`,
        cooldownMinutes: 24 * 60,
      });
    }
  }
}

/** Verifica certificado SSL e domínio. Roda com menos frequência que o check HTTP. */
export async function runSslAndDomainCheck(store: StoreRow & { domain_checked_at?: Date | null }, forceDomain = false) {
  const s = await getSettings();
  const url = new URL(store.url);
  const clientName = store.client_name ?? "";
  const label = `${store.name}${clientName ? ` (${clientName})` : ""}`;

  if (url.protocol === "https:") {
    const ssl = await checkSsl(url.hostname, url.port ? Number(url.port) : 443);
    await query(
      "UPDATE stores SET ssl_valid_from=$2, ssl_valid_to=$3, ssl_issuer=$4, ssl_subject=$5, ssl_error=$6, ssl_checked_at=now() WHERE id=$1",
      [store.id, ssl.validFrom, ssl.validTo, ssl.issuer, ssl.subject, ssl.error],
    );
    if (ssl.validTo) {
      const days = Math.floor((ssl.validTo.getTime() - Date.now()) / 86400000);
      if (days <= s.sslWarningDays) {
        const msg = days < 0 ? `Certificado SSL de ${label} VENCEU há ${-days} dia(s)` : `Certificado SSL de ${label} vence em ${days} dia(s)`;
        const queued = await enqueueAlert({
          type: "ssl_expiring",
          storeId: store.id,
          level: days < 3 ? "critical" : "warning",
          title: `🔒 ${msg}`,
          message: `${msg} (${ssl.validTo.toLocaleDateString("pt-BR")}).\nURL: ${store.url}`,
          dedupeKey: `ssl:${store.id}`,
          cooldownMinutes: 24 * 60,
        });
        if (queued) await addEvent(store.id, store.client_id, "ssl_expiring", "warning", msg);
      }
    }
  } else {
    await query("UPDATE stores SET ssl_error='Loja sem HTTPS', ssl_checked_at=now() WHERE id=$1", [store.id]);
  }

  const domainStale = !store.domain_checked_at || Date.now() - new Date(store.domain_checked_at).getTime() > 12 * 3600_000;
  if (forceDomain || domainStale) {
    const d = await checkDomain(url.hostname, s.domainWarningDays);
    await query(
      "UPDATE stores SET domain_name=$2, domain_expires_at=$3, domain_registrar=$4, domain_status=$5, domain_checked_at=now() WHERE id=$1",
      [store.id, d.domain, d.expiresAt, d.registrar, d.status],
    );
    if (d.status === "unresolved" || d.status === "expired" || d.status === "expiring") {
      const msg =
        d.status === "unresolved"
          ? `Falha na verificação do domínio ${d.domain ?? url.hostname} (não resolve)`
          : d.status === "expired"
            ? `Domínio ${d.domain} está vencido`
            : `Domínio ${d.domain} vence em ${Math.floor((d.expiresAt!.getTime() - Date.now()) / 86400000)} dia(s)`;
      const recent = await one("SELECT 1 FROM events WHERE store_id=$1 AND type='domain' AND created_at > now() - interval '24 hours'", [store.id]);
      if (!recent) await addEvent(store.id, store.client_id, "domain", "warning", `${label}: ${msg}`);
    }
    return d;
  }
  return null;
}

export { logger };
