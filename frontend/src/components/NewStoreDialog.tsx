import { useState, type FormEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api, type Client, type Store } from '../lib/api'
import { Modal } from './Modal'
import { ErrorBox } from './ui'

export function NewStoreDialog({ onClose, clientId }: { onClose: () => void; clientId?: number }) {
  const { data: clients } = useQuery({ queryKey: ['clients', ''], queryFn: () => api.get<Client[]>('/clients') })
  const [form, setForm] = useState({ client_id: clientId ?? 0, name: '', url: 'https://', interval_minutes: 5, slow_threshold_ms: 3000 })
  const [error, setError] = useState<unknown>(null)
  const qc = useQueryClient()
  const nav = useNavigate()

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    setError(null)
    try {
      const s = await api.post<Store>('/stores', { ...form, client_id: Number(form.client_id) })
      qc.invalidateQueries({ queryKey: ['stores'] })
      nav(`/lojas/${s.id}`)
    } catch (err) {
      setError(err)
    }
  }

  return (
    <Modal title="Adicionar loja manualmente" onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <p className="text-xs text-muted">Normalmente as lojas vêm do sistema interno. Use isto para lojas que ainda não estão lá.</p>
        <div>
          <label className="label">Cliente</label>
          <select className="input" required value={form.client_id} onChange={(e) => setForm({ ...form, client_id: Number(e.target.value) })}>
            <option value={0} disabled>Selecione…</option>
            {clients?.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </select>
        </div>
        <div><label className="label">Nome da loja</label><input className="input" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} /></div>
        <div><label className="label">URL</label><input className="input" required type="url" value={form.url} onChange={(e) => setForm({ ...form, url: e.target.value })} /></div>
        <div className="grid grid-cols-2 gap-3">
          <div>
            <label className="label">Verificar a cada</label>
            <select className="input" value={form.interval_minutes} onChange={(e) => setForm({ ...form, interval_minutes: Number(e.target.value) })}>
              {[1, 3, 5, 10].map((m) => <option key={m} value={m}>{m} min</option>)}
            </select>
          </div>
          <div><label className="label">Lento acima de (ms)</label><input className="input" type="number" min={200} value={form.slow_threshold_ms} onChange={(e) => setForm({ ...form, slow_threshold_ms: Number(e.target.value) })} /></div>
        </div>
        <ErrorBox error={error} />
        <div className="flex justify-end gap-2"><button type="button" className="btn-ghost" onClick={onClose}>Cancelar</button><button className="btn-primary">Adicionar</button></div>
      </form>
    </Modal>
  )
}
