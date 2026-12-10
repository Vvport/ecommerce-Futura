import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ExternalLink, Globe2, Lock, RefreshCw, Settings2 } from 'lucide-react'
import { api, type Check, type Incident, type SeriesPoint, type Store } from '../lib/api'
import { daysUntil, ERROR_LABELS, fmtDate, fmtDateTime, fmtDuration, fmtMs, fmtPct, timeAgo } from '../lib/format'
import { useIsAdmin } from '../lib/auth'
import { Card, Empty, IncidentBadge, KV, PageHeader, RANGE_OPTIONS, Segmented, SeverityBadge, Spinner, StatusBadge, StatusDot, type RangeKey } from '../components/ui'
import { ResponseChart } from '../components/charts'
import { Timeline, type Segment } from '../components/Timeline'
import { StoreConfigDialog } from '../components/StoreConfigDialog'

interface DomainInfo { domain: string | null; resolves: boolean; expiresAt: string | null; registrar: string | null; status: string; error: string | null; checkedAt: string }

const HOURS: Record<RangeKey, number> = { '24h': 24, '7d': 168, '30d': 720 }

function DomainBox({ store }: { store: Store }) {
  // consulta em tempo real ao abrir a página
  const q = useQuery({ queryKey: ['domain', store.id], queryFn: () => api.get<DomainInfo>(`/stores/${store.id}/domain`), staleTime: 5 * 60_000 })
  const d = q.data
  const days = daysUntil(d?.expiresAt ?? store.domain_expires_at)
  const status = d?.status ?? store.domain_status
  const tone =
    status === 'ok' ? 'text-green-300 bg-ok/10 ring-ok/25' : status === 'expiring' ? 'text-yellow-300 bg-warn/10 ring-warn/25' : status ? 'text-red-300 bg-bad/10 ring-bad/30' : 'text-slate-300 bg-white/5 ring-white/10'
  const label = { ok: 'Domínio válido', expiring: 'Domínio perto de vencer', expired: 'Domínio vencido', unresolved: 'Domínio não resolve', unknown: 'Não verificado' }[status ?? 'unknown'] ?? status
  return (
    <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${tone}`}>
      <Globe2 className="h-3.5 w-3.5" />
      {q.isFetching ? 'Verificando domínio…' : label}
      {days != null && status !== 'unresolved' && <span className="opacity-70">· vence em {days} dias</span>}
      <button onClick={() => q.refetch()} title="Verificar de novo" className="ml-0.5 opacity-60 hover:opacity-100"><RefreshCw className={`h-3 w-3 ${q.isFetching ? 'animate-spin' : ''}`} /></button>
    </span>
  )
}

export default function StoreDetail() {
  const id = Number(useParams().id)
  const [range, setRange] = useState<RangeKey>('24h')
  const [problemsOnly, setProblemsOnly] = useState(false)
  const [editing, setEditing] = useState(false)
  const isAdmin = useIsAdmin()
  const qc = useQueryClient()

  const store = useQuery({ queryKey: ['store', id], queryFn: () => api.get<Store & { incidents: Incident[] }>(`/stores/${id}`), refetchInterval: 10000 })
  const series = useQuery({ queryKey: ['store', id, 'series', range], queryFn: () => api.get<SeriesPoint[]>(`/stores/${id}/series?range=${range}`), refetchInterval: 60000 })
  const timeline = useQuery({ queryKey: ['store', id, 'timeline', range], queryFn: () => api.get<Segment[]>(`/stores/${id}/timeline?range=${range}`), refetchInterval: 30000 })
  const checks = useQuery({ queryKey: ['store', id, 'checks', problemsOnly], queryFn: () => api.get<Check[]>(`/stores/${id}/checks?limit=100${problemsOnly ? '&problems=1' : ''}`), refetchInterval: 15000 })
  const checkNow = useMutation({
    mutationFn: () => api.post(`/stores/${id}/check-now`),
    onSuccess: () => setTimeout(() => qc.invalidateQueries({ queryKey: ['store', id] }), 6000),
  })

  if (!store.data) return <Spinner />
  const s = store.data
  const sslDays = daysUntil(s.ssl_valid_to)

  return (
    <>
      <PageHeader
        title={<span className="flex items-center gap-3"><StatusDot status={s.status} /> {s.name}</span>}
        subtitle={
          <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
            <a href={s.url} target="_blank" rel="noreferrer noopener" className="inline-flex items-center gap-1 text-blue-300 hover:underline">{s.url} <ExternalLink className="h-3 w-3" /></a>
            <DomainBox store={s} />
          </div>
        }
        actions={
          <>
            <button className="btn-ghost" onClick={() => checkNow.mutate()} disabled={checkNow.isPending}>
              <RefreshCw className={`h-4 w-4 ${checkNow.isPending || (checkNow.isSuccess && store.isFetching) ? 'animate-spin' : ''}`} /> Verificar agora
            </button>
            {isAdmin && <button className="btn-ghost" onClick={() => setEditing(true)}><Settings2 className="h-4 w-4" /> Configurar</button>}
          </>
        }
      />
      {checkNow.isSuccess && <div className="mb-4 rounded-lg border border-brand/30 bg-brand/10 px-3 py-2 text-sm text-blue-200">Verificação pedida. O resultado aparece em alguns segundos.</div>}

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-5">
        <div className="card p-4"><div className="text-xs text-muted">Status</div><div className="mt-2"><StatusBadge status={s.status} /></div><div className="mt-2 line-clamp-2 text-xs text-muted">{s.status_reason}</div></div>
        <div className="card p-4"><div className="text-xs text-muted">Tempo de resposta atual</div><div className="mt-2 text-2xl font-semibold text-white tabular-nums">{fmtMs(s.last_response_ms)}</div><div className="text-xs text-muted">limite {fmtMs(s.slow_threshold_ms)}</div></div>
        <div className="card p-4"><div className="text-xs text-muted">Disponibilidade 24h</div><div className="mt-2 text-2xl font-semibold text-white tabular-nums">{fmtPct(s.uptime_24h)}</div></div>
        <div className="card p-4"><div className="text-xs text-muted">Código HTTP</div><div className="mt-2 text-2xl font-semibold text-white tabular-nums">{s.last_http_code ?? '—'}</div></div>
        <div className="card col-span-2 p-4 lg:col-span-1"><div className="text-xs text-muted">Última verificação</div><div className="mt-2 text-lg font-semibold text-white">{timeAgo(s.last_check_at)}</div><div className="text-xs text-muted">{fmtDateTime(s.last_check_at)} · a cada {s.interval_minutes} min{!s.active && ' · PAUSADO'}</div></div>
      </div>

      <Card className="mt-6" title="Linha do tempo" actions={<Segmented value={range} options={RANGE_OPTIONS} onChange={setRange} />}>
        {timeline.data ? <Timeline segments={timeline.data} hours={HOURS[range]} /> : <Spinner />}
      </Card>

      <div className="mt-6 grid gap-6 xl:grid-cols-3">
        <Card className="xl:col-span-2" title="Gráfico de desempenho" actions={<span className="text-xs text-muted">tempo médio e pico</span>}>
          {series.data ? <ResponseChart data={series.data} range={range} height={240} /> : <Spinner />}
        </Card>
        <div className="space-y-6">
          <Card title={<span className="flex items-center gap-2"><Lock className="h-4 w-4 text-blue-400" /> Certificado SSL</span>} bodyClass="divide-y divide-line px-4 py-1">
            <KV label="Situação">
              {s.ssl_error ? <span className="text-red-300">{s.ssl_error}</span> : sslDays == null ? '—' : sslDays < 0 ? <span className="text-red-300">Vencido</span> : sslDays <= 15 ? <span className="text-yellow-300">Vence em {sslDays} dias</span> : <span className="text-green-300">Válido ({sslDays} dias)</span>}
            </KV>
            <KV label="Válido até">{fmtDate(s.ssl_valid_to)}</KV>
            <KV label="Emitido por">{s.ssl_issuer ?? '—'}</KV>
            <KV label="Domínio do certificado">{s.ssl_subject ?? '—'}</KV>
            <KV label="Verificado">{timeAgo(s.ssl_checked_at)}</KV>
          </Card>
          <Card title="Informações" bodyClass="divide-y divide-line px-4 py-1">
            <KV label="Cliente"><Link to={`/clientes/${s.client_id}`} className="text-blue-300 hover:underline">{s.client_name}</Link></KV>
            <KV label="Domínio">{s.domain_name ?? '—'}</KV>
            <KV label="Domínio expira">{fmtDate(s.domain_expires_at)}</KV>
            <KV label="Registrador">{s.domain_registrar ?? '—'}</KV>
            <KV label="Origem do cadastro">{s.source === 'sync' ? 'Sistema interno' : 'Manual'}</KV>
          </Card>
        </div>
      </div>

      <div className="mt-6 grid gap-6 xl:grid-cols-2">
        <Card title="Incidentes relacionados" bodyClass="">
          {!s.incidents.length ? <Empty>Nenhum incidente registrado.</Empty> : (
            <ul className="divide-y divide-line">
              {s.incidents.map((i) => (
                <li key={i.id}>
                  <Link to={`/incidentes/${i.id}`} className="flex items-center gap-3 px-4 py-3 hover:bg-white/[0.02]">
                    <SeverityBadge severity={i.severity} />
                    <div className="min-w-0 flex-1">
                      <div className="truncate text-sm text-white">#{i.id} · {ERROR_LABELS[i.type] ?? i.type}</div>
                      <div className="text-xs text-muted">{fmtDateTime(i.started_at)} · {i.recovered_at ? fmtDuration(i.duration_seconds) : 'em andamento'}</div>
                    </div>
                    <IncidentBadge status={i.status} />
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </Card>
        <Card
          title="Histórico de verificações (logs)"
          actions={<label className="flex items-center gap-2 text-xs text-muted"><input type="checkbox" checked={problemsOnly} onChange={(e) => setProblemsOnly(e.target.checked)} className="accent-blue-500" /> só erros</label>}
          bodyClass="max-h-[460px] overflow-auto"
        >
          {!checks.data ? <Spinner /> : !checks.data.length ? <Empty>Nenhuma verificação.</Empty> : (
            <table className="w-full min-w-[520px]">
              <thead className="sticky top-0 bg-panel"><tr className="border-b border-line"><th className="th">Horário</th><th className="th">Status</th><th className="th">HTTP</th><th className="th text-right">Tempo</th><th className="th">Detalhe</th></tr></thead>
              <tbody className="divide-y divide-line font-mono text-xs">
                {checks.data.map((c) => (
                  <tr key={c.id}>
                    <td className="px-4 py-2 whitespace-nowrap text-muted">{fmtDateTime(c.checked_at)}</td>
                    <td className="px-4 py-2"><StatusDot status={c.status} pulse={false} /></td>
                    <td className="px-4 py-2">{c.http_code ?? '—'}</td>
                    <td className="px-4 py-2 text-right">{fmtMs(c.response_ms)}</td>
                    <td className="max-w-[260px] truncate px-4 py-2 font-sans text-muted" title={c.error_message ?? ''}>{c.error_message ?? 'OK'}{c.attempts > 1 ? ` · ${c.attempts} tentativas` : ''}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </Card>
      </div>
      {editing && <StoreConfigDialog store={s} onClose={() => setEditing(false)} />}
    </>
  )
}
