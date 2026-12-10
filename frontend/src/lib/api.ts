import axios, { AxiosError } from 'axios'

// O Laravel protege contra CSRF com o cookie XSRF-TOKEN; o axios envia o cabeçalho sozinho.
const http = axios.create({ baseURL: '/api', withCredentials: true, withXSRFToken: true, headers: { Accept: 'application/json' } })

http.interceptors.response.use(
  (r) => r,
  (err: AxiosError<{ error?: string; details?: string[] }>) => {
    const status = err.response?.status ?? 0
    if (status === 401 && !err.config?.url?.startsWith('/auth/')) window.dispatchEvent(new Event('monitorly:logout'))
    const d = err.response?.data
    const msg = d?.error ? (d.details?.length ? `${d.error}: ${d.details.join(' ')}` : d.error) : status ? `Erro ${status}` : 'Sem conexão com o servidor'
    return Promise.reject(new Error(msg))
  },
)

export const api = {
  get: <T>(p: string) => http.get<T>(p).then((r) => r.data),
  post: <T>(p: string, b: unknown = {}) => http.post<T>(p, b).then((r) => r.data),
  put: <T>(p: string, b: unknown) => http.put<T>(p, b).then((r) => r.data),
  patch: <T>(p: string, b: unknown) => http.patch<T>(p, b).then((r) => r.data),
  del: <T>(p: string) => http.delete<T>(p).then((r) => r.data),
  blob: (p: string) => http.get<Blob>(p, { responseType: 'blob' }),
}

export function qs(params: Record<string, string | number | undefined | null | boolean>) {
  const s = new URLSearchParams()
  for (const [k, v] of Object.entries(params)) if (v !== undefined && v !== null && v !== '' && v !== false) s.set(k, String(v))
  const str = s.toString()
  return str ? `?${str}` : ''
}

export type Status = 'online' | 'unstable' | 'offline' | 'unknown'
export type Role = 'admin' | 'support'

export interface User { id: number; name: string; email: string; role: Role; must_change_password: boolean }

export interface Store {
  id: number; name: string; url: string; status: Status; status_reason: string | null; active: boolean
  interval_minutes: number; timeout_ms: number; slow_threshold_ms: number
  last_check_at: string | null; last_response_ms: number | null; last_http_code: number | null
  status_changed_at: string | null; source: 'sync' | 'manual'
  ssl_valid_from: string | null; ssl_valid_to: string | null; ssl_issuer: string | null; ssl_subject: string | null; ssl_error: string | null; ssl_checked_at: string | null
  domain_name: string | null; domain_expires_at: string | null; domain_registrar: string | null; domain_status: string | null; domain_checked_at: string | null
  client_id: number; client_name: string; uptime_24h: number | string | null; pagespeed_mobile?: number | null
  content_watch?: boolean; content_alert?: 'suspicious' | 'changed' | null
}

export interface Incident {
  id: number; store_id: number; client_id: number; type: string; severity: 'warning' | 'critical'
  status: 'aberto' | 'em_atendimento' | 'aguardando_terceiros' | 'resolvido'
  title: string; http_code: number | null; response_ms: number | null
  started_at: string; last_seen_at: string; recovered_at: string | null; resolved_at: string | null
  duration_seconds: number | null; current_duration: number; failure_count: number
  store_name: string; client_name: string; url?: string; assigned_to: number | null; assigned_name?: string | null
}

export interface Check {
  id: number; checked_at: string; status: Exclude<Status, 'unknown'>; http_code: number | null; response_ms: number | null
  error_type: string | null; error_message: string | null; final_url: string | null; attempts: number
  votes: string | VoteSummary | null; main_overruled: boolean
}

// Teste de outros lugares (sondas)
export interface ProbeItem {
  id: number; name: string; city: string | null; active: boolean; status: 'unknown' | 'ok' | 'silent'; version: string | null
  last_ip: string | null; last_seen_at: string | null; created_at: string; checks_1h: number; offline_1h: number; confirms_24h: number
}
export interface LocationView {
  name: string; main: boolean; probe_id?: number; probe_status?: ProbeItem['status']; status: Exclude<Status, 'unknown'> | null
  http_code: number | null; response_ms: number | null; error: string | null; checked_at: string | null
}
export interface VoteSummary { offline: number; total: number; locations: LocationView[] }
export interface StoreLocations {
  enabled: boolean; live: number; waiting: boolean; locations: LocationView[]
  last_vote: (VoteSummary & { checked_at: string; final: Status; main_overruled: boolean }) | null
}

export interface SeriesPoint { time: string; uptime: number | string | null; avg_ms: number | null; max_ms: number | null; offline: number; unstable: number; total: number }

export interface EventItem { id: number; type: string; level: 'info' | 'success' | 'warning' | 'critical'; message: string; created_at: string; store_id: number | null; store_name: string | null; client_name: string | null }

export interface Client {
  id: number; external_id: string; internal_code: string | null; name: string; email: string | null; phone: string | null
  status: string; notes: string | null; synced_at: string | null
  stores: number; online: number; unstable: number; offline: number; active_incidents: number
}

export interface StoreStats {
  store_id: number; store_name: string; url: string; client_id: number; client_name: string; status: Status
  total_checks: number; offline_checks: number; unstable_checks: number; uptime_pct: number | string | null
  avg_ms: number | null; max_ms: number | null; incidents: number; downtime_seconds: number
}

export type SpeedLevel = 'good' | 'average' | 'poor' | 'unknown'
export interface SpeedMetric { value: number; display: string | null; score: number | null }
export interface SpeedSuggestion { id: string; title: string; description: string; link: string | null; display: string | null; savings_ms: number | null; savings_kb: number | null; score: number }
export interface SpeedResult {
  id: number; strategy: 'mobile' | 'desktop'; checked_at: string; score: number | null; level: SpeedLevel; error: string | null
  metrics: Partial<Record<'lcp' | 'fcp' | 'tbt' | 'cls' | 'si', SpeedMetric>> | null
  field: ({ overall: string | null; origin_fallback: boolean } & Partial<Record<'lcp' | 'inp' | 'cls', { value: number; category: string | null }>>) | null
  suggestions: SpeedSuggestion[] | null
}
export interface SpeedInfo {
  configured: boolean
  latest: { mobile: SpeedResult | null; desktop: SpeedResult | null }
  history: { strategy: 'mobile' | 'desktop'; checked_at: string; score: number }[]
}

export interface ContentChange {
  id: number; status: 'aberta' | 'aceita' | 'normalizada'; suspicious: boolean
  reasons: { type: string; text: string }[]; new_domains: string[]; change_percent: number | null
  detected_at: string; last_seen_at: string; seen_count: number; resolved_at: string | null; resolved_by_name: string | null
  before_title: string | null; after_title: string | null; before_words: number | null; after_words: number | null
}
export interface ContentInfo {
  enabled: boolean; threshold: number
  baseline: { title: string; word_count: number; domains: string[]; captured_at: string; updated_at: string | null; accepted_by_name: string | null } | null
  open: ContentChange | null
  history: ContentChange[]
}

export type ServerStatus = 'unknown' | 'ok' | 'warning' | 'attack' | 'silent'
export interface IpCount { ip: string; count: number }
export interface ServerReport {
  received_at: string; window_seconds: number; requests: number; rpm: number; unique_ips: number
  s2xx: number; s3xx: number; s4xx: number; s5xx: number; login_posts: number; scans: number
  load1: number | null; cpus: number | null; mem_used_pct: number | null; disk_used_pct: number | null; connections: number | null; syn_recv: number | null
  top_ips?: IpCount[]; login_top?: IpCount[]; scan_top?: IpCount[]; scan_examples?: string[]; log_errors?: string[]
}
export interface ServerItem {
  id: number; name: string; active: boolean; status: ServerStatus; status_reason: string | null; hostname: string | null
  last_report_at: string | null; agent_version: string | null; last: ServerReport | null; open_findings: number
}
export interface ServerFinding {
  id: number; kind: string; label: string; level: 'warning' | 'critical'; message: string; details: Record<string, unknown> | null
  started_at: string; last_seen_at: string; ended_at: string | null; seen_count: number
}
export interface ServerDetail extends Omit<ServerItem, 'last' | 'open_findings'> { last_ip: string | null; created_at: string; last: ServerReport | null; findings: ServerFinding[] }
export interface ServerPoint { time: string; rpm: number; max_rpm: number; unique_ips: number; s5xx: number; login_posts: number; scans: number; load1: number | null; cpus: number | null }
