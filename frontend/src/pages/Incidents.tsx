import { Link, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api, qs, type Incident } from '../lib/api'
import { ERROR_LABELS, fmtDateTime, fmtDuration, fmtMs } from '../lib/format'
import { Card, Empty, IncidentBadge, PageHeader, Segmented, SeverityBadge, Spinner } from '../components/ui'

const FILTERS = [
  { value: 'ativos', label: 'Ativos' },
  { value: 'aberto', label: 'Abertos' },
  { value: 'em_atendimento', label: 'Em atendimento' },
  { value: 'aguardando_terceiros', label: 'Aguardando terceiros' },
  { value: 'resolvido', label: 'Resolvidos' },
  { value: 'todos', label: 'Todos' },
]

export default function Incidents() {
  const [params, setParams] = useSearchParams()
  const f = params.get('f') ?? 'ativos'
  const query = f === 'ativos' ? { active: 1 } : f === 'todos' ? {} : { status: f }
  const { data, isLoading } = useQuery({ queryKey: ['incidents', f], queryFn: () => api.get<Incident[]>(`/incidents${qs(query)}`), refetchInterval: 15000 })

  return (
    <>
      <PageHeader title="Incidentes" subtitle="Gerados automaticamente quando uma loja cai ou apresenta anomalia" />
      <div className="mb-4 overflow-x-auto"><Segmented value={f} options={FILTERS} onChange={(v) => setParams({ f: v })} /></div>
      <Card bodyClass="overflow-x-auto">
        {isLoading ? <Spinner /> : !data?.length ? <Empty>Nenhum incidente aqui. 🎉</Empty> : (
          <table className="w-full min-w-[960px]">
            <thead className="border-b border-line"><tr><th className="th">#</th><th className="th">Gravidade</th><th className="th">Cliente / Loja</th><th className="th">Tipo de falha</th><th className="th">Início</th><th className="th text-right">HTTP</th><th className="th text-right">Resposta</th><th className="th text-right">Duração</th><th className="th">Status</th></tr></thead>
            <tbody className="divide-y divide-line">
              {data.map((i) => (
                <tr key={i.id} className="hover:bg-white/[0.02]">
                  <td className="td font-mono text-xs"><Link to={`/incidentes/${i.id}`} className="text-blue-300 hover:underline">#{i.id}</Link></td>
                  <td className="td"><SeverityBadge severity={i.severity} /></td>
                  <td className="td"><Link to={`/incidentes/${i.id}`} className="font-medium text-white hover:text-blue-300">{i.client_name}</Link><div className="text-xs text-muted">{i.store_name}</div></td>
                  <td className="td">{ERROR_LABELS[i.type] ?? i.type}</td>
                  <td className="td whitespace-nowrap text-muted">{fmtDateTime(i.started_at)}</td>
                  <td className="td text-right tabular-nums">{i.http_code ?? '—'}</td>
                  <td className="td text-right tabular-nums">{fmtMs(i.response_ms)}</td>
                  <td className="td whitespace-nowrap text-right tabular-nums">
                    {fmtDuration(i.current_duration)}
                    {!i.recovered_at && <div className="text-[11px] font-semibold text-red-300">em andamento</div>}
                  </td>
                  <td className="td"><IncidentBadge status={i.status} />{i.assigned_name && <div className="mt-1 text-[11px] text-muted">{i.assigned_name}</div>}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </Card>
    </>
  )
}
