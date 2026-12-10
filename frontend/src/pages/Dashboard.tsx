import { useState, type ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { AlertTriangle, Building2, CheckCircle2, Gauge, Globe, Timer, WifiOff, Activity } from 'lucide-react'
import { api, type EventItem, type SeriesPoint, type Status } from '../lib/api'
import { fmtMs, fmtPct, timeAgo } from '../lib/format'
import { Card, Empty, PageHeader, RANGE_OPTIONS, Segmented, Spinner, StatusBadge, type RangeKey } from '../components/ui'
import { ResponseChart, UptimeChart } from '../components/charts'
import { EventFeed } from '../components/EventFeed'

interface Summary {
  clients: number; stores: number; online: number; offline: number; unstable: number; unknown: number
  active_incidents: number; availability_24h: number | null; avg_response_ms_24h: number | null
  attention: { id: number; name: string; url: string; status: Status; status_reason: string; status_changed_at: string; client_name: string }[]
}

function Stat({ label, value, icon, tone = 'default', to, hint }: { label: string; value: ReactNode; icon: ReactNode; tone?: 'default' | 'ok' | 'warn' | 'bad' | 'brand'; to?: string; hint?: string }) {
  const tones = {
    default: 'text-slate-300 bg-white/5',
    ok: 'text-ok bg-ok/10',
    warn: 'text-warn bg-warn/10',
    bad: 'text-bad bg-bad/10',
    brand: 'text-blue-400 bg-brand/10',
  }
  const body = (
    <div className="card group h-full p-4 transition hover:border-slate-700">
      <div className="flex items-center justify-between">
        <span className="text-xs font-medium text-muted">{label}</span>
        <span className={`grid h-7 w-7 place-items-center rounded-lg ${tones[tone]}`}>{icon}</span>
      </div>
      <div className="mt-3 text-2xl font-semibold tracking-tight text-white tabular-nums">{value}</div>
      {hint && <div className="mt-0.5 text-[11px] text-muted">{hint}</div>}
    </div>
  )
  return to ? <Link to={to}>{body}</Link> : body
}

export default function Dashboard() {
  const [range, setRange] = useState<RangeKey>('24h')
  const summary = useQuery({ queryKey: ['dashboard', 'summary'], queryFn: () => api.get<Summary>('/dashboard/summary'), refetchInterval: 15000 })
  const series = useQuery({ queryKey: ['dashboard', 'series', range], queryFn: () => api.get<SeriesPoint[]>(`/dashboard/series?range=${range}`), refetchInterval: 60000 })
  const events = useQuery({ queryKey: ['dashboard', 'events'], queryFn: () => api.get<EventItem[]>('/dashboard/events?limit=15'), refetchInterval: 15000 })

  if (!summary.data) return <Spinner />
  const s = summary.data
  const i = 'h-4 w-4'

  return (
    <>
      <PageHeader
        title="Visão geral"
        subtitle={<span className="inline-flex items-center gap-1.5"><span className="relative h-2 w-2 rounded-full bg-ok text-ok pulse-ring" /> Monitoramento ativo · atualiza a cada 15s</span>}
      />

      <div className="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-8">
        <Stat label="Clientes" value={s.clients} icon={<Building2 className={i} />} to="/clientes" />
        <Stat label="Lojas monitoradas" value={s.stores} icon={<Globe className={i} />} tone="brand" to="/lojas" />
        <Stat label="Online" value={s.online} icon={<CheckCircle2 className={i} />} tone="ok" to="/lojas?status=online" />
        <Stat label="Instáveis" value={s.unstable} icon={<Activity className={i} />} tone="warn" to="/lojas?status=unstable" />
        <Stat label="Offline" value={s.offline} icon={<WifiOff className={i} />} tone="bad" to="/lojas?status=offline" />
        <Stat label="Incidentes ativos" value={s.active_incidents} icon={<AlertTriangle className={i} />} tone={s.active_incidents ? 'bad' : 'default'} to="/incidentes" />
        <Stat label="Disponibilidade média" value={fmtPct(s.availability_24h)} icon={<Gauge className={i} />} tone="ok" hint="últimas 24h" />
        <Stat label="Tempo médio de resposta" value={fmtMs(s.avg_response_ms_24h)} icon={<Timer className={i} />} tone="brand" hint="últimas 24h" />
      </div>

      {s.attention.length > 0 && (
        <Card
          className="mt-6 border-bad/30"
          title={<span className="flex items-center gap-2"><AlertTriangle className="h-4 w-4 text-bad" /> Precisa de atenção ({s.attention.length})</span>}
          bodyClass=""
        >
          <ul className="divide-y divide-line">
            {s.attention.map((a) => (
              <li key={a.id}>
                <Link to={`/lojas/${a.id}`} className="flex flex-col gap-1 px-4 py-3 transition hover:bg-white/[0.02] sm:flex-row sm:items-center sm:gap-4">
                  <StatusBadge status={a.status} />
                  <div className="min-w-0 flex-1">
                    <div className="truncate text-sm font-medium text-white">{a.name} <span className="font-normal text-muted">· {a.client_name}</span></div>
                    <div className="truncate text-xs text-muted">{a.status_reason}</div>
                  </div>
                  <div className="text-xs text-muted">desde {timeAgo(a.status_changed_at).replace('há ', '')}</div>
                </Link>
              </li>
            ))}
          </ul>
        </Card>
      )}

      <div className="mt-6 grid gap-6 xl:grid-cols-3">
        <div className="space-y-6 xl:col-span-2">
          <Card title="Disponibilidade" actions={<Segmented value={range} options={RANGE_OPTIONS} onChange={setRange} />}>
            {series.data ? <UptimeChart data={series.data} range={range} /> : <Spinner />}
          </Card>
          <Card title="Desempenho (tempo de resposta)" actions={<span className="text-xs text-muted">média e pico · {RANGE_OPTIONS.find((r) => r.value === range)?.label}</span>}>
            {series.data ? <ResponseChart data={series.data} range={range} /> : <Spinner />}
          </Card>
        </div>
        <Card title="Atividades recentes" bodyClass="max-h-[560px] overflow-y-auto">
          {events.data ? <EventFeed events={events.data} /> : events.isError ? <Empty>Erro ao carregar</Empty> : <Spinner />}
        </Card>
      </div>
    </>
  )
}
