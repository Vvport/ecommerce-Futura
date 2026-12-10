export class ApiError extends Error {
  status: number
  constructor(status: number, message: string) {
    super(message)
    this.status = status
  }
}

async function request<T>(method: string, path: string, body?: unknown): Promise<T> {
  const res = await fetch(`/api${path}`, {
    method,
    credentials: 'same-origin',
    headers: body !== undefined ? { 'content-type': 'application/json' } : undefined,
    body: body !== undefined ? JSON.stringify(body) : undefined,
  })
  if (res.status === 401 && !path.startsWith('/auth/')) {
    window.dispatchEvent(new Event('monitorly:logout'))
  }
  const data = res.headers.get('content-type')?.includes('json') ? await res.json() : null
  if (!res.ok) {
    const msg = data?.error ?? `Erro ${res.status}`
    throw new ApiError(res.status, data?.details ? `${msg}: ${data.details.join('; ')}` : msg)
  }
  return data as T
}

export const api = {
  get: <T,>(p: string) => request<T>('GET', p),
  post: <T,>(p: string, b: unknown = {}) => request<T>('POST', p, b),
  put: <T,>(p: string, b: unknown) => request<T>('PUT', p, b),
  patch: <T,>(p: string, b: unknown) => request<T>('PATCH', p, b),
  del: <T,>(p: string) => request<T>('DELETE', p),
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
  client_id: number; client_name: string; uptime_24h: number | null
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
}

export interface SeriesPoint { time: string; uptime: number | null; avg_ms: number | null; max_ms: number | null; offline: number; unstable: number; total: number }

export interface EventItem { id: number; type: string; level: 'info' | 'success' | 'warning' | 'critical'; message: string; created_at: string; store_id: number | null; store_name: string | null; client_name: string | null }

export interface Client {
  id: number; external_id: string; internal_code: string | null; name: string; email: string | null; phone: string | null
  status: string; notes: string | null; synced_at: string | null
  stores: number; online: number; unstable: number; offline: number; active_incidents: number
}

export interface StoreStats {
  store_id: number; store_name: string; url: string; client_id: number; client_name: string; status: Status
  total_checks: number; offline_checks: number; unstable_checks: number; uptime_pct: number | null
  avg_ms: number | null; max_ms: number | null; incidents: number; downtime_seconds: number
}
