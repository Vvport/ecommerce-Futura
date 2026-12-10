import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Plus, Search } from 'lucide-react'
import { api, qs, type Store } from '../lib/api'
import { fmtMs, fmtPct, timeAgo } from '../lib/format'
import { useIsAdmin } from '../lib/auth'
import { Card, Empty, PageHeader, Segmented, Spinner, StatusBadge } from '../components/ui'
import { NewStoreDialog } from '../components/NewStoreDialog'

const FILTERS = [
  { value: '', label: 'Todas' },
  { value: 'offline', label: 'Offline' },
  { value: 'unstable', label: 'Instáveis' },
  { value: 'online', label: 'Online' },
]

export default function Stores() {
  const [params, setParams] = useSearchParams()
  const status = params.get('status') ?? ''
  const [q, setQ] = useState('')
  const [creating, setCreating] = useState(false)
  const isAdmin = useIsAdmin()
  const { data, isLoading } = useQuery({
    queryKey: ['stores', status, q],
    queryFn: () => api.get<Store[]>(`/stores${qs({ status, q })}`),
    refetchInterval: 15000,
  })

  return (
    <>
      <PageHeader
        title="Lojas monitoradas"
        subtitle="Status em tempo real de cada e-commerce"
        actions={isAdmin && <button className="btn-primary" onClick={() => setCreating(true)}><Plus className="h-4 w-4" /> Adicionar loja</button>}
      />
      <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <Segmented value={status} options={FILTERS} onChange={(v) => setParams(v ? { status: v } : {})} />
        <div className="relative sm:w-72">
          <Search className="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-slate-500" />
          <input className="input pl-9" placeholder="Buscar loja, URL ou cliente" value={q} onChange={(e) => setQ(e.target.value)} />
        </div>
      </div>
      <Card bodyClass="overflow-x-auto">
        {isLoading ? <Spinner /> : !data?.length ? <Empty>Nenhuma loja encontrada.</Empty> : (
          <table className="w-full min-w-[820px]">
            <thead className="border-b border-line">
              <tr><th className="th">Status</th><th className="th">Loja</th><th className="th">Cliente</th><th className="th text-right">Resposta</th><th className="th text-right">Uptime 24h</th><th className="th">Última verificação</th><th className="th">Intervalo</th></tr>
            </thead>
            <tbody className="divide-y divide-line">
              {data.map((s) => (
                <tr key={s.id} className={`transition hover:bg-white/[0.02] ${!s.active ? 'opacity-50' : ''}`}>
                  <td className="td"><StatusBadge status={s.status} /></td>
                  <td className="td max-w-[320px]">
                    <Link to={`/lojas/${s.id}`} className="block truncate font-medium text-white hover:text-blue-300">{s.name}</Link>
                    <div className="truncate text-xs text-muted">{s.url}</div>
                    {s.status !== 'online' && s.status_reason && <div className="mt-0.5 truncate text-xs text-yellow-200/70">{s.status_reason}</div>}
                  </td>
                  <td className="td"><Link to={`/clientes/${s.client_id}`} className="text-slate-300 hover:text-blue-300">{s.client_name}</Link></td>
                  <td className="td text-right tabular-nums">{fmtMs(s.last_response_ms)}</td>
                  <td className="td text-right tabular-nums">{fmtPct(s.uptime_24h)}</td>
                  <td className="td text-muted">{s.active ? timeAgo(s.last_check_at) : 'pausado'}</td>
                  <td className="td text-muted">{s.interval_minutes} min</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </Card>
      {creating && <NewStoreDialog onClose={() => setCreating(false)} />}
    </>
  )
}
