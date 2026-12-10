import { useState, type FormEvent } from 'react'
import { KeyRound } from 'lucide-react'
import { Card, ErrorBox, PageHeader } from '../components/ui'
import { Logo } from '../components/Layout'
import { api } from '../lib/api'
import { useAuth } from '../lib/auth'
import { ROLE_LABEL } from '../lib/format'

export default function Account({ forced = false }: { forced?: boolean }) {
  const { user, refresh, logout } = useAuth()
  const [current, setCurrent] = useState('')
  const [next, setNext] = useState('')
  const [confirm, setConfirm] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [ok, setOk] = useState(false)

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    setError(null)
    setOk(false)
    if (next !== confirm) return setError(new Error('As senhas não conferem'))
    try {
      await api.post('/auth/password', { current, next })
      setOk(true)
      setCurrent(''); setNext(''); setConfirm('')
      await refresh()
    } catch (err) {
      setError(err)
    }
  }

  const form = (
    <form onSubmit={submit} className="space-y-4">
      <div><label className="label">Senha atual</label><input className="input" type="password" required value={current} onChange={(e) => setCurrent(e.target.value)} autoComplete="current-password" /></div>
      <div><label className="label">Nova senha (mínimo 8 caracteres)</label><input className="input" type="password" required minLength={8} value={next} onChange={(e) => setNext(e.target.value)} autoComplete="new-password" /></div>
      <div><label className="label">Repita a nova senha</label><input className="input" type="password" required value={confirm} onChange={(e) => setConfirm(e.target.value)} autoComplete="new-password" /></div>
      <ErrorBox error={error} />
      {ok && <div className="rounded-lg border border-ok/30 bg-ok/10 px-3 py-2 text-sm text-green-300">Senha alterada.</div>}
      <button className="btn-primary"><KeyRound className="h-4 w-4" /> Salvar nova senha</button>
    </form>
  )

  if (forced)
    return (
      <div className="grid min-h-full place-items-center px-4">
        <div className="w-full max-w-sm">
          <div className="mb-6 flex justify-center"><Logo /></div>
          <div className="card p-6">
            <h1 className="text-lg font-semibold text-white">Crie uma nova senha</h1>
            <p className="mb-4 mt-1 text-sm text-muted">Por segurança, troque a senha provisória antes de continuar.</p>
            {form}
            <button onClick={logout} className="mt-3 text-xs text-muted hover:text-slate-200">Sair</button>
          </div>
        </div>
      </div>
    )

  return (
    <>
      <PageHeader title="Minha conta" subtitle={`${user?.name} · ${user?.email} · ${ROLE_LABEL[user?.role ?? 'support']}`} />
      <Card title="Trocar senha" className="max-w-md">{form}</Card>
    </>
  )
}
