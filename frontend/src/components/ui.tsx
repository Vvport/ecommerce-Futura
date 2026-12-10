import type { ReactNode } from 'react'
import { Loader2 } from 'lucide-react'
import { STATUS_LABEL, INCIDENT_STATUS } from '../lib/format'
import type { Status } from '../lib/api'

const statusStyle: Record<string, { dot: string; pill: string }> = {
  online: { dot: 'bg-ok text-ok', pill: 'bg-ok/10 text-green-300 ring-ok/25' },
  unstable: { dot: 'bg-warn text-warn', pill: 'bg-warn/10 text-yellow-300 ring-warn/25' },
  offline: { dot: 'bg-bad text-bad', pill: 'bg-bad/10 text-red-300 ring-bad/30' },
  unknown: { dot: 'bg-slate-500 text-slate-500', pill: 'bg-slate-500/10 text-slate-300 ring-slate-500/25' },
}

export function StatusDot({ status, pulse = true }: { status: Status | string; pulse?: boolean }) {
  const s = statusStyle[status] ?? statusStyle.unknown
  return <span className={`relative inline-block h-2.5 w-2.5 shrink-0 rounded-full ${s.dot} ${pulse && status !== 'online' && status !== 'unknown' ? 'pulse-ring' : ''}`} />
}

export function StatusBadge({ status }: { status: Status | string }) {
  const s = statusStyle[status] ?? statusStyle.unknown
  return (
    <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset ${s.pill}`}>
      <StatusDot status={status} pulse={false} />
      {STATUS_LABEL[status] ?? status}
    </span>
  )
}

const incStyle: Record<string, string> = {
  aberto: 'bg-bad/10 text-red-300 ring-bad/30',
  em_atendimento: 'bg-brand/10 text-blue-300 ring-brand/30',
  aguardando_terceiros: 'bg-warn/10 text-yellow-300 ring-warn/25',
  resolvido: 'bg-ok/10 text-green-300 ring-ok/25',
}
export function IncidentBadge({ status }: { status: string }) {
  return <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset ${incStyle[status]}`}>{INCIDENT_STATUS[status]}</span>
}

export function SeverityBadge({ severity }: { severity: string }) {
  return severity === 'critical' ? (
    <span className="rounded bg-bad/15 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-red-300">Crítico</span>
  ) : (
    <span className="rounded bg-warn/15 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-yellow-300">Alerta</span>
  )
}

export function PageHeader({ title, subtitle, actions }: { title: ReactNode; subtitle?: ReactNode; actions?: ReactNode }) {
  return (
    <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
      <div className="min-w-0">
        <h1 className="truncate text-xl font-semibold tracking-tight text-white sm:text-2xl">{title}</h1>
        {subtitle && <div className="mt-1 text-sm text-muted">{subtitle}</div>}
      </div>
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </div>
  )
}

export function Card({ title, actions, children, className = '', bodyClass = 'p-4' }: { title?: ReactNode; actions?: ReactNode; children: ReactNode; className?: string; bodyClass?: string }) {
  return (
    <section className={`card ${className}`}>
      {(title || actions) && (
        <header className="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
          <h2 className="text-sm font-semibold text-slate-100">{title}</h2>
          {actions}
        </header>
      )}
      <div className={bodyClass}>{children}</div>
    </section>
  )
}

export function Spinner({ label = 'Carregando…' }: { label?: string }) {
  return (
    <div className="flex items-center justify-center gap-2 py-16 text-sm text-muted">
      <Loader2 className="h-4 w-4 animate-spin" /> {label}
    </div>
  )
}

export function Empty({ children }: { children: ReactNode }) {
  return <div className="px-4 py-10 text-center text-sm text-muted">{children}</div>
}

export function ErrorBox({ error }: { error: unknown }) {
  if (!error) return null
  return <div className="rounded-lg border border-bad/30 bg-bad/10 px-3 py-2 text-sm text-red-300">{(error as Error).message}</div>
}

export function Segmented<T extends string>({ value, options, onChange }: { value: T; options: { value: T; label: string }[]; onChange: (v: T) => void }) {
  return (
    <div className="inline-flex rounded-lg border border-line bg-panel-2 p-0.5">
      {options.map((o) => (
        <button
          key={o.value}
          onClick={() => onChange(o.value)}
          className={`rounded-md px-3 py-1 text-xs font-medium transition ${value === o.value ? 'bg-brand-strong text-white shadow' : 'text-muted hover:text-slate-200'}`}
        >
          {o.label}
        </button>
      ))}
    </div>
  )
}

export const RANGE_OPTIONS = [
  { value: '24h' as const, label: '24 horas' },
  { value: '7d' as const, label: '7 dias' },
  { value: '30d' as const, label: '30 dias' },
]
export type RangeKey = '24h' | '7d' | '30d'

export function KV({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="flex items-start justify-between gap-4 py-2 text-sm">
      <span className="shrink-0 text-muted">{label}</span>
      <span className="min-w-0 break-words text-right text-slate-100">{children}</span>
    </div>
  )
}
