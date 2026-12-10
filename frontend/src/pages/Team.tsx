import { useState, type FormEvent } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { KeyRound, Pencil, Plus } from 'lucide-react'
import { api, type Role } from '../lib/api'
import { fmtDateTime, ROLE_LABEL } from '../lib/format'
import { Card, ErrorBox, PageHeader, Spinner } from '../components/ui'
import { Modal } from '../components/Modal'

interface TeamUser { id: number; name: string; email: string; role: Role; active: boolean; last_login_at: string | null; alerts: string[] }
interface AlertType { type: string; label: string }

function UserDialog({ user, alertTypes, onClose }: { user?: TeamUser; alertTypes: AlertType[]; onClose: (tempPassword?: string, email?: string) => void }) {
  const [form, setForm] = useState({ name: user?.name ?? '', email: user?.email ?? '', role: user?.role ?? ('support' as Role), active: user?.active ?? true, alerts: user?.alerts ?? alertTypes.map((a) => a.type) })
  const [error, setError] = useState<unknown>(null)
  const submit = async (e: FormEvent) => {
    e.preventDefault()
    try {
      if (user) {
        await api.put(`/admin/users/${user.id}`, form)
        onClose()
      } else {
        const r = await api.post<{ temporaryPassword?: string }>('/admin/users', form)
        onClose(r.temporaryPassword, form.email)
      }
    } catch (err) {
      setError(err)
    }
  }
  const toggle = (t: string) => setForm({ ...form, alerts: form.alerts.includes(t) ? form.alerts.filter((x) => x !== t) : [...form.alerts, t] })
  return (
    <Modal title={user ? 'Editar funcionário' : 'Novo funcionário'} onClose={() => onClose()}>
      <form onSubmit={submit} className="space-y-4">
        <div><label className="label">Nome</label><input className="input" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} /></div>
        <div><label className="label">E-mail</label><input className="input" type="email" required value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} /></div>
        <div>
          <label className="label">Perfil</label>
          <div className="grid grid-cols-2 gap-2">
            {(['support', 'admin'] as Role[]).map((r) => (
              <button type="button" key={r} onClick={() => setForm({ ...form, role: r })} className={`rounded-lg border px-3 py-2 text-left text-sm ${form.role === r ? 'border-brand bg-brand/15 text-white' : 'border-line bg-panel-2 text-muted'}`}>
                <div className="font-medium">{ROLE_LABEL[r]}</div>
                <div className="text-[11px] opacity-70">{r === 'admin' ? 'Acesso completo' : 'Acompanha lojas e incidentes'}</div>
              </button>
            ))}
          </div>
        </div>
        <div>
          <label className="label">Recebe por e-mail os alertas de</label>
          <div className="grid gap-1.5 sm:grid-cols-2">
            {alertTypes.map((a) => (
              <label key={a.type} className="flex items-center gap-2 text-sm text-slate-300"><input type="checkbox" className="accent-blue-500" checked={form.alerts.includes(a.type)} onChange={() => toggle(a.type)} /> {a.label}</label>
            ))}
          </div>
        </div>
        {user && <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="accent-blue-500" checked={form.active} onChange={(e) => setForm({ ...form, active: e.target.checked })} /> Acesso ativo</label>}
        {!user && <p className="text-xs text-muted">Uma senha provisória será gerada. O funcionário troca no primeiro acesso.</p>}
        <ErrorBox error={error} />
        <div className="flex justify-end gap-2"><button type="button" className="btn-ghost" onClick={() => onClose()}>Cancelar</button><button className="btn-primary">Salvar</button></div>
      </form>
    </Modal>
  )
}

export default function Team() {
  const qc = useQueryClient()
  const users = useQuery({ queryKey: ['admin', 'users'], queryFn: () => api.get<TeamUser[]>('/admin/users') })
  const settings = useQuery({ queryKey: ['admin', 'settings'], queryFn: () => api.get<{ alertTypes: AlertType[] }>('/admin/settings') })
  const [editing, setEditing] = useState<TeamUser | 'new' | null>(null)
  const [temp, setTemp] = useState<{ email: string; password: string } | null>(null)

  const close = (password?: string, email?: string) => {
    setEditing(null)
    if (password) setTemp({ email: email ?? '', password })
    qc.invalidateQueries({ queryKey: ['admin', 'users'] })
  }
  const reset = async (u: TeamUser) => {
    if (!window.confirm(`Gerar nova senha provisória para ${u.name}?`)) return
    const r = await api.post<{ temporaryPassword: string }>(`/admin/users/${u.id}/reset-password`)
    setTemp({ email: u.email, password: r.temporaryPassword })
  }

  if (!users.data || !settings.data) return <Spinner />
  const labels = Object.fromEntries(settings.data.alertTypes.map((a) => [a.type, a.label]))

  return (
    <>
      <PageHeader title="Funcionários" subtitle="Acessos ao painel e quem recebe cada alerta" actions={<button className="btn-primary" onClick={() => setEditing('new')}><Plus className="h-4 w-4" /> Novo funcionário</button>} />
      {temp && (
        <div className="mb-4 rounded-lg border border-brand/30 bg-brand/10 px-4 py-3 text-sm text-blue-100">
          Senha provisória de <b>{temp.email}</b>: <code className="rounded bg-black/40 px-2 py-0.5 font-mono text-white">{temp.password}</code>
          <span className="ml-2 text-xs text-blue-200/70">Anote agora, ela não aparece de novo.</span>
          <button className="ml-3 text-xs underline" onClick={() => setTemp(null)}>ok</button>
        </div>
      )}
      <Card bodyClass="overflow-x-auto">
        <table className="w-full min-w-[820px]">
          <thead className="border-b border-line"><tr><th className="th">Nome</th><th className="th">Perfil</th><th className="th">Alertas por e-mail</th><th className="th">Último acesso</th><th className="th" /></tr></thead>
          <tbody className="divide-y divide-line">
            {users.data.map((u) => (
              <tr key={u.id} className={!u.active ? 'opacity-50' : ''}>
                <td className="td"><div className="font-medium text-white">{u.name}</div><div className="text-xs text-muted">{u.email}{!u.active && ' · desativado'}</div></td>
                <td className="td"><span className={`rounded-full px-2 py-0.5 text-xs ring-1 ring-inset ${u.role === 'admin' ? 'text-blue-300 ring-brand/30' : 'text-slate-300 ring-white/10'}`}>{ROLE_LABEL[u.role]}</span></td>
                <td className="td max-w-[320px] text-xs text-muted">{u.alerts.length ? u.alerts.map((a) => labels[a]).join(', ') : 'nenhum'}</td>
                <td className="td text-muted">{fmtDateTime(u.last_login_at)}</td>
                <td className="td text-right whitespace-nowrap">
                  <button className="btn-ghost px-2 py-1" title="Editar" onClick={() => setEditing(u)}><Pencil className="h-3.5 w-3.5" /></button>{' '}
                  <button className="btn-ghost px-2 py-1" title="Nova senha" onClick={() => reset(u)}><KeyRound className="h-3.5 w-3.5" /></button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>
      {editing && <UserDialog user={editing === 'new' ? undefined : editing} alertTypes={settings.data.alertTypes} onClose={close} />}
    </>
  )
}
