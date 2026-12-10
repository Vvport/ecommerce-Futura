const TZ = 'America/Sao_Paulo'

export const fmtDateTime = (d?: string | Date | null) =>
  d ? new Date(d).toLocaleString('pt-BR', { timeZone: TZ, day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—'
export const fmtDate = (d?: string | Date | null) => (d ? new Date(d).toLocaleDateString('pt-BR', { timeZone: TZ }) : '—')
export const fmtTime = (d?: string | Date | null) =>
  d ? new Date(d).toLocaleTimeString('pt-BR', { timeZone: TZ, hour: '2-digit', minute: '2-digit', second: '2-digit' }) : '—'

export const fmtMs = (v?: number | null) => (v == null ? '—' : v >= 10000 ? `${(v / 1000).toFixed(1)} s` : `${v} ms`)
export const fmtPct = (v?: number | null) => (v == null ? '—' : `${Number(v).toFixed(2).replace('.', ',')}%`)

export function fmtDuration(seconds?: number | null) {
  if (seconds == null) return '—'
  const s = Math.max(0, Math.round(seconds))
  const d = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60)
  const parts: string[] = []
  if (d) parts.push(`${d}d`)
  if (h) parts.push(`${h}h`)
  if (m) parts.push(`${m}min`)
  if (!parts.length) parts.push(`${s % 60}s`)
  return parts.join(' ')
}

export function timeAgo(d?: string | null) {
  if (!d) return 'nunca'
  const s = Math.round((Date.now() - new Date(d).getTime()) / 1000)
  if (s < 60) return `há ${Math.max(s, 1)}s`
  if (s < 3600) return `há ${Math.floor(s / 60)} min`
  if (s < 86400) return `há ${Math.floor(s / 3600)} h`
  return `há ${Math.floor(s / 86400)} dias`
}

export const daysUntil = (d?: string | null) => (d ? Math.floor((new Date(d).getTime() - Date.now()) / 86400000) : null)

export const STATUS_LABEL: Record<string, string> = { online: 'Online', unstable: 'Instável', offline: 'Offline', unknown: 'Aguardando' }
export const INCIDENT_STATUS: Record<string, string> = {
  aberto: 'Aberto', em_atendimento: 'Em atendimento', aguardando_terceiros: 'Aguardando terceiros', resolvido: 'Resolvido',
}
export const ERROR_LABELS: Record<string, string> = {
  timeout: 'Timeout', dns: 'Falha de DNS', connection: 'Falha de conexão', ssl: 'Erro de SSL',
  http_4xx: 'Erro HTTP 4xx', http_5xx: 'Erro HTTP 5xx', too_many_redirects: 'Redirecionamentos demais',
  unexpected_redirect: 'Redirecionamento inesperado', blocked: 'URL bloqueada', slow: 'Lentidão',
  intermittent: 'Erro intermitente', unknown: 'Erro desconhecido', recovered: 'Recuperação', ssl_expiring: 'SSL perto de vencer',
  domain: 'Domínio', recurring: 'Falhas recorrentes',
}
export const ROLE_LABEL: Record<string, string> = { admin: 'Administrador', support: 'Suporte técnico' }
