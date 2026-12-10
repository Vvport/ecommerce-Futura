import { useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api, qs, type Client, type Incident, type SeriesPoint, type Store, type StoreStats } from '../lib/api'
import { ERROR_LABELS, fmtDateTime, fmtDuration, fmtMs, fmtPct } from '../lib/format'
import { Card, Empty, IncidentBadge, PageHeader, RANGE_OPTIONS, Segmented, SeverityBadge, Spinner, StatusBadge, type RangeKey } from '../components/ui'
import { ResponseChart, UptimeChart } from '../components/charts'
import { ReportButton } from '../components/ReportButton'

interface Report {
  from: string; to: string; stores: StoreStats[]; incidents: Incident[]
  totals: { checks: number; uptime_pct: number | null; avg_ms: number | null; max_ms: number | null; incidents: number; downtime_seconds: number }
}

const iso = (d: Date) => d.toISOString().slice(0, 10)
const TYPES = ['offline', 'timeout', 'dns', 'connection', 'ssl', 'http_5xx', 'http_4xx', 'slow', 'intermittent', 'unexpected_redirect']

export default function Reports() {
  const [clientId, setClientId] = useState('')
  const [storeId, setStoreId] = useState('')
  const [from, setFrom] = useState(iso(new Date(Date.now() - 30 * 86400000)))
  const [to, setTo] = useState(iso(new Date()))
  const [type, setType] = useState('')
  const [range, setRange] = useState<RangeKey>('30d')

  const clients = useQuery({ queryKey: ['clients', ''], queryFn: () => api.get<Client[]>('/clients') })
  const stores = useQuery({ queryKey: ['stores', '', ''], queryFn: () => api.get<Store[]>('/stores') })
  const filteredStores = useMemo(() => (stores.data ?? []).filter((s) => !clientId || s.client_id === Number(clientId)), [stores.data, clientId])

  const params = { clientId, storeId, from, to, type }
  const report = useQuery({ queryKey: ['report', params], queryFn: () => api.get<Report>(`/reports/summary${qs(params)}`) })
  const series = useQuery({ queryKey: ['report-series', clientId, storeId, range], queryFn: () => api.get<SeriesPoint[]>(`/reports/series${qs({ clientId, storeId, range })}`) })

  const t = report.data?.totals
  const tile = (label: string, value: string) => (
    <div className="card p-4"><div className="text-xs text-muted">{label}</div><div className="mt-2 text-xl font-semibold text-white tabular-nums">{value}</div></div>
  )

  return (
    <>
      <PageHeader title="Histórico e relatórios" subtitle="Consulte o histórico completo e gere relatórios por cliente" actions={clientId ? <ReportButton clientId={Number(clientId)} from={from} to={to} type={type} /> : <span className="text-xs text-muted">Escolha um cliente para gerar o PDF</span>} />

      <Card className="mb-6">
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
          <div>
            <label className="label">Cliente</label>
            <select className="input" value={clientId} onChange={(e) => { setClientId(e.target.value); setStoreId('') }}>
              <option value="">Todos</option>
              {clients.data?.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
          </div>
          <div>
            <label className="label">Loja</label>
            <select className="input" value={storeId} onChange={(e) => setStoreId(e.target.value)}>
              <option value="">Todas</option>
              {filteredStores.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
            </select>
          </div>
          <div><label className="label">De</label><input type="date" className="input [color-scheme:dark]" value={from} max={to} onChange={(e) => setFrom(e.target.value)} /></div>
          <div><label className="label">Até</label><input type="date" className="input [color-scheme:dark]" value={to} min={from} onChange={(e) => setTo(e.target.value)} /></div>
          <div>
            <label className="label">Tipo de ocorrência</label>
            <select className="input" value={type} onChange={(e) => setType(e.target.value)}>
              <option value="">Todas</option>
              {TYPES.map((x) => <option key={x} value={x}>{x === 'offline' ? 'Indisponibilidade (críticos)' : ERROR_LABELS[x]}</option>)}
            </select>
          </div>
        </div>
      </Card>

      {!t ? <Spinner /> : (
        <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
          {tile('Uptime', fmtPct(t.uptime_pct))}
          {tile('Tempo médio de resposta', fmtMs(t.avg_ms))}
          {tile('Maior tempo de resposta', fmtMs(t.max_ms))}
          {tile('Incidentes', String(t.incidents))}
          {tile('Indisponibilidade acumulada', fmtDuration(t.downtime_seconds))}
          {tile('Verificações', t.checks.toLocaleString('pt-BR'))}
        </div>
      )}

      <div className="mt-6 grid gap-6 xl:grid-cols-2">
        <Card title="Histórico de disponibilidade" actions={<Segmented value={range} options={RANGE_OPTIONS} onChange={setRange} />}>
          {series.data ? <UptimeChart data={series.data} range={range} /> : <Spinner />}
        </Card>
        <Card title="Histórico de tempo de resposta">
          {series.data ? <ResponseChart data={series.data} range={range} /> : <Spinner />}
        </Card>
      </div>

      <Card className="mt-6" title="Por loja" bodyClass="overflow-x-auto">
        {!report.data ? <Spinner /> : !report.data.stores.length ? <Empty>Sem dados.</Empty> : (
          <table className="w-full min-w-[900px]">
            <thead className="border-b border-line"><tr><th className="th">Loja</th><th className="th">Cliente</th><th className="th">Agora</th><th className="th text-right">Uptime</th><th className="th text-right">Médio</th><th className="th text-right">Maior</th><th className="th text-right">Incidentes</th><th className="th text-right">Fora do ar</th></tr></thead>
            <tbody className="divide-y divide-line">
              {report.data.stores.map((s) => (
                <tr key={s.store_id} className="hover:bg-white/[0.02]">
                  <td className="td"><Link to={`/lojas/${s.store_id}`} className="text-white hover:text-blue-300">{s.store_name}</Link></td>
                  <td className="td text-muted">{s.client_name}</td>
                  <td className="td"><StatusBadge status={s.status} /></td>
                  <td className={`td text-right tabular-nums ${s.uptime_pct != null && s.uptime_pct < 99 ? 'text-yellow-300' : ''}`}>{fmtPct(s.uptime_pct)}</td>
                  <td className="td text-right tabular-nums">{fmtMs(s.avg_ms)}</td>
                  <td className="td text-right tabular-nums">{fmtMs(s.max_ms)}</td>
                  <td className="td text-right tabular-nums">{s.incidents}</td>
                  <td className="td text-right tabular-nums">{fmtDuration(s.downtime_seconds)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </Card>

      <Card className="mt-6" title={`Ocorrências no período${report.data ? ` (${report.data.incidents.length})` : ''}`} bodyClass="max-h-[520px] overflow-auto">
        {!report.data ? <Spinner /> : !report.data.incidents.length ? <Empty>Nenhuma ocorrência.</Empty> : (
          <table className="w-full min-w-[820px]">
            <thead className="sticky top-0 border-b border-line bg-panel"><tr><th className="th">#</th><th className="th">Gravidade</th><th className="th">Loja</th><th className="th">Tipo</th><th className="th">Início</th><th className="th text-right">Duração</th><th className="th">Status</th></tr></thead>
            <tbody className="divide-y divide-line">
              {report.data.incidents.map((i) => (
                <tr key={i.id} className="hover:bg-white/[0.02]">
                  <td className="td font-mono text-xs"><Link className="text-blue-300 hover:underline" to={`/incidentes/${i.id}`}>#{i.id}</Link></td>
                  <td className="td"><SeverityBadge severity={i.severity} /></td>
                  <td className="td">{i.store_name}<div className="text-xs text-muted">{i.client_name}</div></td>
                  <td className="td">{ERROR_LABELS[i.type] ?? i.type}</td>
                  <td className="td whitespace-nowrap text-muted">{fmtDateTime(i.started_at)}</td>
                  <td className="td text-right tabular-nums">{fmtDuration(i.current_duration)}</td>
                  <td className="td"><IncidentBadge status={i.status} /></td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </Card>
    </>
  )
}
