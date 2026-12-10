import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil } from 'lucide-react'
import { api, type Incident, type Store, type StoreStats } from '../lib/api'
import { ERROR_LABELS, fmtDateTime, fmtDuration, fmtMs, fmtPct, timeAgo } from '../lib/format'
import { useIsAdmin } from '../lib/auth'
import { Card, Empty, IncidentBadge, KV, PageHeader, SeverityBadge, Spinner, StatusBadge } from '../components/ui'
import { ReportButton } from '../components/ReportButton'

interface ClientDetailData {
  id: number; external_id: string; internal_code: string | null; name: string; email: string | null; phone: string | null
  status: string; notes: string | null; synced_at: string | null
  stores: Store[]; stats30d: StoreStats[]; incidents: Incident[]
}

export default function ClientDetail() {
  const id = Number(useParams().id)
  const isAdmin = useIsAdmin()
  const qc = useQueryClient()
  const { data } = useQuery({ queryKey: ['client', id], queryFn: () => api.get<ClientDetailData>(`/clients/${id}`), refetchInterval: 15000 })
  const [editing, setEditing] = useState(false)
  const [notes, setNotes] = useState('')
  const save = useMutation({
    mutationFn: () => api.patch(`/clients/${id}`, { notes: notes || null }),
    onSuccess: () => { setEditing(false); qc.invalidateQueries({ queryKey: ['client', id] }) },
  })

  if (!data) return <Spinner />
  const stat = (sid: number) => data.stats30d.find((s) => s.store_id === sid)

  return (
    <>
      <PageHeader title={data.name} subtitle={`ID do cadastro ${data.external_id}${data.internal_code ? ` · código ${data.internal_code}` : ''}`} actions={<ReportButton clientId={id} label="Relatório PDF (30 dias)" />} />
      <div className="grid gap-6 xl:grid-cols-3">
        <Card title="Dados do cliente" bodyClass="divide-y divide-line px-4 py-1">
          <KV label="Empresa">{data.name}</KV>
          <KV label="E-mail">{data.email ?? '—'}</KV>
          <KV label="Telefone">{data.phone || '—'}</KV>
          <KV label="Identificador interno">{data.internal_code ?? '—'}</KV>
          <KV label="ID do cadastro">{data.external_id}</KV>
          <KV label="Status"><span className="capitalize">{data.status}</span></KV>
          <KV label="Sincronizado">{timeAgo(data.synced_at)}</KV>
          <div className="py-3">
            <div className="mb-1 flex items-center justify-between text-sm text-muted">
              Observações internas
              {isAdmin && !editing && <button onClick={() => { setNotes(data.notes ?? ''); setEditing(true) }} className="text-blue-300 hover:text-blue-200"><Pencil className="h-3.5 w-3.5" /></button>}
            </div>
            {editing ? (
              <div className="space-y-2">
                <textarea className="input min-h-24" value={notes} onChange={(e) => setNotes(e.target.value)} />
                <div className="flex justify-end gap-2"><button className="btn-ghost" onClick={() => setEditing(false)}>Cancelar</button><button className="btn-primary" onClick={() => save.mutate()}>Salvar</button></div>
              </div>
            ) : <p className="whitespace-pre-line text-sm text-slate-300">{data.notes || '—'}</p>}
          </div>
        </Card>

        <Card className="xl:col-span-2" title="Lojas e monitoramento (últimos 30 dias)" bodyClass="overflow-x-auto">
          {!data.stores.length ? <Empty>Nenhuma loja vinculada.</Empty> : (
            <table className="w-full min-w-[640px]">
              <thead className="border-b border-line"><tr><th className="th">Loja</th><th className="th">Status</th><th className="th text-right">Uptime</th><th className="th text-right">Tempo médio</th><th className="th text-right">Incidentes</th><th className="th text-right">Fora do ar</th></tr></thead>
              <tbody className="divide-y divide-line">
                {data.stores.map((s) => {
                  const st = stat(s.id)
                  return (
                    <tr key={s.id} className="hover:bg-white/[0.02]">
                      <td className="td"><Link to={`/lojas/${s.id}`} className="font-medium text-white hover:text-blue-300">{s.name}</Link><div className="text-xs text-muted">{s.url}</div></td>
                      <td className="td"><StatusBadge status={s.status} /></td>
                      <td className="td text-right tabular-nums">{fmtPct(st?.uptime_pct)}</td>
                      <td className="td text-right tabular-nums">{fmtMs(st?.avg_ms)}</td>
                      <td className="td text-right tabular-nums">{st?.incidents ?? 0}</td>
                      <td className="td text-right tabular-nums">{fmtDuration(st?.downtime_seconds)}</td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          )}
        </Card>
      </div>

      <Card className="mt-6" title="Incidentes recentes" bodyClass="">
        {!data.incidents.length ? <Empty>Nenhum incidente.</Empty> : (
          <ul className="divide-y divide-line">
            {data.incidents.map((i) => (
              <li key={i.id}>
                <Link to={`/incidentes/${i.id}`} className="flex items-center gap-3 px-4 py-3 hover:bg-white/[0.02]">
                  <SeverityBadge severity={i.severity} />
                  <div className="min-w-0 flex-1">
                    <div className="truncate text-sm text-white">#{i.id} · {i.store_name} · {ERROR_LABELS[i.type] ?? i.type}</div>
                    <div className="text-xs text-muted">{fmtDateTime(i.started_at)} · {i.recovered_at ? fmtDuration(i.duration_seconds) : 'em andamento'}</div>
                  </div>
                  <IncidentBadge status={i.status} />
                </Link>
              </li>
            ))}
          </ul>
        )}
      </Card>
    </>
  )
}
