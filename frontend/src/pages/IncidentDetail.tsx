import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bot, MessageSquare, Send, UserCog } from 'lucide-react'
import { api, type Check, type Incident } from '../lib/api'
import { ERROR_LABELS, fmtDateTime, fmtDuration, fmtMs, INCIDENT_STATUS } from '../lib/format'
import { Card, ErrorBox, IncidentBadge, KV, PageHeader, SeverityBadge, Spinner, StatusBadge, StatusDot } from '../components/ui'

interface Update { id: number; kind: 'system' | 'comment' | 'status'; message: string; created_at: string; user_name: string | null }
type Detail = Incident & { updates: Update[]; checks: Check[]; store_status: string }

export default function IncidentDetail() {
  const id = Number(useParams().id)
  const qc = useQueryClient()
  const { data } = useQuery({ queryKey: ['incident', id], queryFn: () => api.get<Detail>(`/incidents/${id}`), refetchInterval: 15000 })
  const team = useQuery({ queryKey: ['team'], queryFn: () => api.get<{ id: number; name: string }[]>('/team') })
  const [comment, setComment] = useState('')
  const refresh = () => { qc.invalidateQueries({ queryKey: ['incident', id] }); qc.invalidateQueries({ queryKey: ['incidents'] }) }
  const addComment = useMutation({ mutationFn: () => api.post(`/incidents/${id}/comments`, { message: comment }), onSuccess: () => { setComment(''); refresh() } })
  const update = useMutation({ mutationFn: (body: object) => api.patch(`/incidents/${id}`, body), onSuccess: refresh })

  if (!data) return <Spinner />
  const icon = (k: Update['kind']) =>
    k === 'system' ? <Bot className="h-3.5 w-3.5 text-blue-300" /> : k === 'status' ? <UserCog className="h-3.5 w-3.5 text-yellow-300" /> : <MessageSquare className="h-3.5 w-3.5 text-slate-300" />

  return (
    <>
      <PageHeader
        title={<span className="flex items-center gap-3">Incidente #{data.id} <SeverityBadge severity={data.severity} /></span>}
        subtitle={<>{data.title} · <Link to={`/clientes/${data.client_id}`} className="text-blue-300 hover:underline">{data.client_name}</Link></>}
        actions={<IncidentBadge status={data.status} />}
      />

      <div className="grid gap-6 xl:grid-cols-3">
        <div className="space-y-6">
          <Card title="Detalhes" bodyClass="divide-y divide-line px-4 py-1">
            <KV label="Cliente afetado">{data.client_name}</KV>
            <KV label="Loja"><Link to={`/lojas/${data.store_id}`} className="text-blue-300 hover:underline">{data.store_name}</Link></KV>
            <KV label="Status da loja agora"><StatusBadge status={data.store_status} /></KV>
            <KV label="Tipo de falha">{ERROR_LABELS[data.type] ?? data.type}</KV>
            <KV label="Início">{fmtDateTime(data.started_at)}</KV>
            <KV label="Recuperação">{data.recovered_at ? fmtDateTime(data.recovered_at) : <span className="font-semibold text-red-300">ainda com problema</span>}</KV>
            <KV label="Duração">{fmtDuration(data.current_duration)}</KV>
            <KV label="Código HTTP">{data.http_code ?? '—'}</KV>
            <KV label="Tempo de resposta">{fmtMs(data.response_ms)}</KV>
            <KV label="Falhas registradas">{data.failure_count}</KV>
          </Card>
          <Card title="Atendimento">
            <div className="space-y-3">
              <div>
                <label className="label">Status do incidente</label>
                <select className="input" value={data.status} onChange={(e) => update.mutate({ status: e.target.value })}>
                  {Object.entries(INCIDENT_STATUS).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                </select>
              </div>
              <div>
                <label className="label">Responsável</label>
                <select className="input" value={data.assigned_to ?? ''} onChange={(e) => update.mutate({ assigned_to: e.target.value ? Number(e.target.value) : null })}>
                  <option value="">Ninguém</option>
                  {team.data?.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                </select>
              </div>
              <ErrorBox error={update.error} />
            </div>
          </Card>
        </div>

        <Card className="xl:col-span-2" title="Histórico de atualizações" bodyClass="p-0">
          <ol className="relative space-y-0 px-4 py-4">
            {data.updates.map((u) => (
              <li key={u.id} className="relative flex gap-3 pb-5 last:pb-0">
                <div className="absolute left-[13px] top-7 bottom-0 w-px bg-line last:hidden" />
                <div className="z-10 grid h-7 w-7 shrink-0 place-items-center rounded-full border border-line bg-panel-2">{icon(u.kind)}</div>
                <div className="min-w-0 flex-1 pt-0.5">
                  <div className="text-xs text-muted">
                    <span className="font-medium text-slate-300">{u.kind === 'system' ? 'Monitorly' : u.user_name ?? 'Usuário removido'}</span> · {fmtDateTime(u.created_at)}
                  </div>
                  <div className={`mt-1 whitespace-pre-line text-sm ${u.kind === 'comment' ? 'rounded-lg border border-line bg-panel-2 px-3 py-2 text-slate-200' : 'text-slate-300'}`}>{u.message}</div>
                </div>
              </li>
            ))}
          </ol>
          <form onSubmit={(e) => { e.preventDefault(); if (comment.trim()) addComment.mutate() }} className="border-t border-line p-4">
            <label className="label">Comentário interno</label>
            <textarea className="input min-h-20" placeholder="Ex.: Liguei para o cliente, servidor reiniciado…" value={comment} onChange={(e) => setComment(e.target.value)} />
            <ErrorBox error={addComment.error} />
            <div className="mt-2 flex justify-end"><button className="btn-primary" disabled={!comment.trim() || addComment.isPending}><Send className="h-4 w-4" /> Adicionar</button></div>
          </form>
        </Card>
      </div>

      <Card className="mt-6" title="Verificações durante o incidente" bodyClass="max-h-80 overflow-auto">
        <table className="w-full min-w-[600px] font-mono text-xs">
          <tbody className="divide-y divide-line">
            {data.checks.map((c) => (
              <tr key={c.id}>
                <td className="px-4 py-2 whitespace-nowrap text-muted">{fmtDateTime(c.checked_at)}</td>
                <td className="px-4 py-2"><StatusDot status={c.status} pulse={false} /></td>
                <td className="px-4 py-2">{c.http_code ?? '—'}</td>
                <td className="px-4 py-2 text-right">{fmtMs(c.response_ms)}</td>
                <td className="px-4 py-2 font-sans text-muted">{c.error_message ?? 'OK'}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>
    </>
  )
}
