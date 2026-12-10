import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { RefreshCw, Search } from 'lucide-react'
import { api, qs, type Client } from '../lib/api'
import { useIsAdmin } from '../lib/auth'
import { Card, Empty, ErrorBox, PageHeader, Spinner } from '../components/ui'

export default function Clients() {
  const [q, setQ] = useState('')
  const isAdmin = useIsAdmin()
  const qc = useQueryClient()
  const { data, isLoading } = useQuery({ queryKey: ['clients', q], queryFn: () => api.get<Client[]>(`/clients${qs({ q })}`), refetchInterval: 30000 })
  const sync = useMutation({
    mutationFn: () => api.post<{ clients: number; stores: number; source: string }>('/clients/sync'),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['clients'] }),
  })

  return (
    <>
      <PageHeader
        title="Clientes"
        subtitle="Cadastro puxado do sistema interno da empresa"
        actions={isAdmin && (
          <button className="btn-ghost" onClick={() => sync.mutate()} disabled={sync.isPending}>
            <RefreshCw className={`h-4 w-4 ${sync.isPending ? 'animate-spin' : ''}`} /> Sincronizar agora
          </button>
        )}
      />
      {sync.isSuccess && <div className="mb-4 rounded-lg border border-ok/30 bg-ok/10 px-3 py-2 text-sm text-green-300">Sincronizado: {sync.data.clients} clientes e {sync.data.stores} lojas ({sync.data.source}).</div>}
      <ErrorBox error={sync.error} />
      <div className="mb-4 relative sm:w-80">
        <Search className="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-slate-500" />
        <input className="input pl-9" placeholder="Buscar por nome, ID, código ou e-mail" value={q} onChange={(e) => setQ(e.target.value)} />
      </div>
      <Card bodyClass="overflow-x-auto">
        {isLoading ? <Spinner /> : !data?.length ? <Empty>Nenhum cliente encontrado.</Empty> : (
          <table className="w-full min-w-[860px]">
            <thead className="border-b border-line"><tr><th className="th">Empresa</th><th className="th">ID cadastro</th><th className="th">Código interno</th><th className="th">Contato</th><th className="th">Status</th><th className="th">Lojas</th><th className="th text-right">Incidentes ativos</th></tr></thead>
            <tbody className="divide-y divide-line">
              {data.map((c) => (
                <tr key={c.id} className="hover:bg-white/[0.02]">
                  <td className="td"><Link to={`/clientes/${c.id}`} className="font-medium text-white hover:text-blue-300">{c.name}</Link></td>
                  <td className="td font-mono text-xs text-muted">{c.external_id}</td>
                  <td className="td font-mono text-xs text-muted">{c.internal_code ?? '—'}</td>
                  <td className="td text-xs"><div className="text-slate-300">{c.email ?? '—'}</div><div className="text-muted">{c.phone}</div></td>
                  <td className="td"><span className={`rounded-full px-2 py-0.5 text-xs capitalize ring-1 ring-inset ${c.status === 'ativo' ? 'text-green-300 ring-ok/25' : 'text-yellow-300 ring-warn/25'}`}>{c.status}</span></td>
                  <td className="td">
                    <div className="flex items-center gap-2 text-xs tabular-nums">
                      <span className="text-slate-300">{c.stores}</span>
                      {c.online > 0 && <span className="text-green-400">● {c.online}</span>}
                      {c.unstable > 0 && <span className="text-yellow-400">● {c.unstable}</span>}
                      {c.offline > 0 && <span className="text-red-400">● {c.offline}</span>}
                    </div>
                  </td>
                  <td className={`td text-right tabular-nums ${c.active_incidents ? 'font-semibold text-red-300' : 'text-muted'}`}>{c.active_incidents}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </Card>
    </>
  )
}
