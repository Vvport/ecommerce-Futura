import { useQuery } from '@tanstack/react-query'
import { api } from '../lib/api'
import { fmtDateTime } from '../lib/format'
import { Card, Empty, PageHeader, Spinner } from '../components/ui'

interface Row { id: number; action: string; entity: string | null; entity_id: string | null; details: unknown; ip: string | null; created_at: string; user_name: string | null }

const ACTIONS: Record<string, string> = {
  login: 'Entrou no sistema', login_falhou: 'Tentativa de login falhou', trocou_senha: 'Trocou a senha', editou_cliente: 'Editou cliente',
  sincronizou_clientes: 'Sincronizou clientes', configurou_loja: 'Configurou loja', cadastrou_loja: 'Cadastrou loja', excluiu_loja: 'Excluiu loja',
  atualizou_incidente: 'Atualizou incidente', gerou_relatorio_pdf: 'Gerou relatório PDF', cadastrou_funcionario: 'Cadastrou funcionário',
  editou_funcionario: 'Editou funcionário', resetou_senha: 'Gerou nova senha', alterou_configuracoes: 'Alterou configurações',
}

export default function Audit() {
  const { data } = useQuery({ queryKey: ['admin', 'audit'], queryFn: () => api.get<Row[]>('/admin/audit?limit=300'), refetchInterval: 30000 })
  return (
    <>
      <PageHeader title="Auditoria" subtitle="Registro das ações administrativas e acessos" />
      <Card bodyClass="overflow-x-auto">
        {!data ? <Spinner /> : !data.length ? <Empty>Nada registrado.</Empty> : (
          <table className="w-full min-w-[820px]">
            <thead className="border-b border-line"><tr><th className="th">Quando</th><th className="th">Quem</th><th className="th">Ação</th><th className="th">Item</th><th className="th">Detalhes</th><th className="th">IP</th></tr></thead>
            <tbody className="divide-y divide-line">
              {data.map((r) => (
                <tr key={r.id}>
                  <td className="td whitespace-nowrap text-muted">{fmtDateTime(r.created_at)}</td>
                  <td className="td">{r.user_name ?? '—'}</td>
                  <td className={`td ${r.action === 'login_falhou' ? 'text-red-300' : 'text-white'}`}>{ACTIONS[r.action] ?? r.action}</td>
                  <td className="td text-muted">{r.entity ? `${r.entity}${r.entity_id ? ` #${r.entity_id}` : ''}` : '—'}</td>
                  <td className="td max-w-[320px] truncate font-mono text-[11px] text-muted" title={r.details ? JSON.stringify(r.details) : ''}>{r.details ? JSON.stringify(r.details) : '—'}</td>
                  <td className="td font-mono text-xs text-muted">{r.ip ?? '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </Card>
    </>
  )
}
