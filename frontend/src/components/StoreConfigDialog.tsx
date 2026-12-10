import { useState, type FormEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { useQueryClient } from '@tanstack/react-query'
import { api, type Store } from '../lib/api'
import { Modal } from './Modal'
import { ErrorBox } from './ui'

export function StoreConfigDialog({ store, onClose }: { store: Store; onClose: () => void }) {
  const [form, setForm] = useState({
    active: store.active,
    interval_minutes: store.interval_minutes,
    timeout_ms: store.timeout_ms,
    slow_threshold_ms: store.slow_threshold_ms,
  })
  const [error, setError] = useState<unknown>(null)
  const qc = useQueryClient()
  const nav = useNavigate()

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    try {
      await api.patch(`/stores/${store.id}`, form)
      qc.invalidateQueries({ queryKey: ['store', store.id] })
      qc.invalidateQueries({ queryKey: ['stores'] })
      onClose()
    } catch (err) {
      setError(err)
    }
  }
  const remove = async () => {
    if (!window.confirm(`Excluir a loja "${store.name}" e todo o histórico dela?`)) return
    try {
      await api.del(`/stores/${store.id}`)
      qc.invalidateQueries({ queryKey: ['stores'] })
      nav('/lojas')
    } catch (err) {
      setError(err)
    }
  }

  return (
    <Modal title="Configurar monitoramento" onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <label className="flex items-center gap-3 rounded-lg border border-line bg-panel-2 px-3 py-2.5 text-sm">
          <input type="checkbox" className="h-4 w-4 accent-blue-500" checked={form.active} onChange={(e) => setForm({ ...form, active: e.target.checked })} />
          Monitoramento ativo
        </label>
        <div>
          <label className="label">Intervalo entre verificações</label>
          <div className="grid grid-cols-4 gap-2">
            {[1, 3, 5, 10].map((m) => (
              <button type="button" key={m} onClick={() => setForm({ ...form, interval_minutes: m })}
                className={`rounded-lg border px-3 py-2 text-sm ${form.interval_minutes === m ? 'border-brand bg-brand/15 text-white' : 'border-line bg-panel-2 text-muted hover:text-white'}`}>
                {m} min
              </button>
            ))}
          </div>
        </div>
        <div className="grid grid-cols-2 gap-3">
          <div><label className="label">Lento acima de (ms)</label><input type="number" min={200} max={60000} className="input" value={form.slow_threshold_ms} onChange={(e) => setForm({ ...form, slow_threshold_ms: Number(e.target.value) })} /></div>
          <div><label className="label">Timeout (ms)</label><input type="number" min={2000} max={60000} className="input" value={form.timeout_ms} onChange={(e) => setForm({ ...form, timeout_ms: Number(e.target.value) })} /></div>
        </div>
        <ErrorBox error={error} />
        <div className="flex items-center justify-between gap-2">
          {store.source === 'manual' ? <button type="button" className="btn-danger" onClick={remove}>Excluir loja</button> : <span />}
          <div className="flex gap-2"><button type="button" className="btn-ghost" onClick={onClose}>Cancelar</button><button className="btn-primary">Salvar</button></div>
        </div>
      </form>
    </Modal>
  )
}
