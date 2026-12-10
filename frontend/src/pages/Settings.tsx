import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Mail, MessageCircle, Save, Send } from 'lucide-react'
import { api } from '../lib/api'
import { fmtDateTime } from '../lib/format'
import { Card, ErrorBox, PageHeader, Spinner } from '../components/ui'

interface Settings {
  retries: number; retryDelaySeconds: number; alertCooldownMinutes: number; sslWarningDays: number
  domainWarningDays: number; recurringThreshold: number; discordTypes: string[]
}
interface SettingsResp { settings: Settings; alertTypes: { type: string; label: string }[]; channels: { email: boolean; discord: boolean }; clientSource: string }
interface Notif { id: number; type: string; title: string; status: string; attempts: number; last_error: string | null; created_at: string }

function Num({ label, hint, value, onChange, min, max }: { label: string; hint: string; value: number; onChange: (v: number) => void; min: number; max: number }) {
  return (
    <div>
      <label className="label">{label}</label>
      <input type="number" className="input" min={min} max={max} value={value} onChange={(e) => onChange(Number(e.target.value))} />
      <p className="mt-1 text-[11px] text-muted">{hint}</p>
    </div>
  )
}

export default function SettingsPage() {
  const qc = useQueryClient()
  const { data } = useQuery({ queryKey: ['admin', 'settings'], queryFn: () => api.get<SettingsResp>('/admin/settings') })
  const notifs = useQuery({ queryKey: ['admin', 'notifications'], queryFn: () => api.get<Notif[]>('/admin/notifications'), refetchInterval: 15000 })
  const [s, setS] = useState<Settings | null>(null)
  useEffect(() => { if (data) setS(data.settings) }, [data])
  const save = useMutation({ mutationFn: () => api.put('/admin/settings', s), onSuccess: () => qc.invalidateQueries({ queryKey: ['admin', 'settings'] }) })
  const test = useMutation({ mutationFn: (channel: 'email' | 'discord') => api.post('/admin/settings/test', { channel }) })

  if (!data || !s) return <Spinner />
  const set = (k: keyof Settings) => (v: number) => setS({ ...s, [k]: v })
  const chip = (on: boolean) => <span className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${on ? 'bg-ok/15 text-green-300' : 'bg-white/5 text-muted'}`}>{on ? 'configurado' : 'não configurado'}</span>

  return (
    <>
      <PageHeader title="Configurações" subtitle="Regras de monitoramento e alertas" actions={<button className="btn-primary" onClick={() => save.mutate()} disabled={save.isPending}><Save className="h-4 w-4" /> Salvar</button>} />
      <ErrorBox error={save.error} />
      {save.isSuccess && <div className="mb-4 rounded-lg border border-ok/30 bg-ok/10 px-3 py-2 text-sm text-green-300">Configurações salvas.</div>}

      <div className="grid gap-6 xl:grid-cols-2">
        <Card title="Monitoramento">
          <div className="grid gap-4 sm:grid-cols-2">
            <Num label="Tentativas extras antes de dar offline" hint="Evita falso positivo: só marca offline se falhar todas." value={s.retries} min={0} max={5} onChange={set('retries')} />
            <Num label="Espera entre tentativas (segundos)" hint="Tempo entre uma tentativa e outra." value={s.retryDelaySeconds} min={1} max={60} onChange={set('retryDelaySeconds')} />
            <Num label="Avisar SSL com antecedência (dias)" hint="Alerta quando o certificado estiver perto de vencer." value={s.sslWarningDays} min={1} max={90} onChange={set('sslWarningDays')} />
            <Num label="Avisar domínio com antecedência (dias)" hint="Alerta quando o domínio estiver perto de vencer." value={s.domainWarningDays} min={1} max={180} onChange={set('domainWarningDays')} />
          </div>
          <p className="mt-4 text-xs text-muted">Intervalo de verificação, limite de lentidão e timeout são ajustados em cada loja (botão “Configurar”).</p>
        </Card>

        <Card title="Alertas">
          <div className="grid gap-4 sm:grid-cols-2">
            <Num label="Agrupar alertas repetidos (minutos)" hint="O mesmo alerta da mesma loja não é repetido dentro desse tempo." value={s.alertCooldownMinutes} min={1} max={1440} onChange={set('alertCooldownMinutes')} />
            <Num label="Falhas recorrentes a partir de" hint="Quantidade de incidentes em 24h para avisar falha recorrente." value={s.recurringThreshold} min={2} max={50} onChange={set('recurringThreshold')} />
          </div>
          <div className="mt-5">
            <div className="label">Enviar no Discord (servidor do suporte)</div>
            <div className="grid gap-1.5 sm:grid-cols-2">
              {data.alertTypes.map((a) => (
                <label key={a.type} className="flex items-center gap-2 text-sm text-slate-300">
                  <input type="checkbox" className="accent-blue-500" checked={s.discordTypes.includes(a.type)}
                    onChange={() => setS({ ...s, discordTypes: s.discordTypes.includes(a.type) ? s.discordTypes.filter((x) => x !== a.type) : [...s.discordTypes, a.type] })} />
                  {a.label}
                </label>
              ))}
            </div>
            <p className="mt-2 text-xs text-muted">Quem recebe cada alerta por e-mail é definido em Funcionários.</p>
          </div>
        </Card>

        <Card title="Canais de notificação">
          <div className="space-y-3">
            <div className="flex items-center justify-between gap-3 rounded-lg border border-line bg-panel-2 px-3 py-3">
              <div className="flex items-center gap-3"><Mail className="h-5 w-5 text-blue-400" /><div><div className="text-sm font-medium text-white">E-mail (SMTP)</div><div className="text-xs text-muted">Variáveis SMTP_* no arquivo .env do servidor</div></div></div>
              <div className="flex items-center gap-2">{chip(data.channels.email)}<button className="btn-ghost px-2.5 py-1 text-xs" disabled={!data.channels.email || test.isPending} onClick={() => test.mutate('email')}><Send className="h-3 w-3" /> Testar</button></div>
            </div>
            <div className="flex items-center justify-between gap-3 rounded-lg border border-line bg-panel-2 px-3 py-3">
              <div className="flex items-center gap-3"><MessageCircle className="h-5 w-5 text-indigo-400" /><div><div className="text-sm font-medium text-white">Discord (webhook)</div><div className="text-xs text-muted">Variável DISCORD_WEBHOOK_URL no .env</div></div></div>
              <div className="flex items-center gap-2">{chip(data.channels.discord)}<button className="btn-ghost px-2.5 py-1 text-xs" disabled={!data.channels.discord || test.isPending} onClick={() => test.mutate('discord')}><Send className="h-3 w-3" /> Testar</button></div>
            </div>
            {test.isSuccess && <div className="text-sm text-green-300">Mensagem de teste enviada.</div>}
            <ErrorBox error={test.error} />
            <p className="text-xs text-muted">Fonte dos clientes: <b className="text-slate-300">{data.clientSource === 'mock' ? 'dados fictícios (teste)' : 'sistema interno'}</b></p>
          </div>
        </Card>

        <Card title="Últimos alertas disparados" bodyClass="max-h-80 overflow-y-auto">
          {!notifs.data?.length ? <div className="p-4 text-sm text-muted">Nenhum alerta ainda.</div> : (
            <ul className="divide-y divide-line">
              {notifs.data.map((n) => (
                <li key={n.id} className="flex items-start justify-between gap-3 px-4 py-2.5 text-sm">
                  <div className="min-w-0"><div className="truncate text-slate-200">{n.title}</div><div className="text-xs text-muted">{fmtDateTime(n.created_at)}{n.last_error ? ` · ${n.last_error}` : ''}</div></div>
                  <span className={`shrink-0 rounded-full px-2 py-0.5 text-[11px] ${{ sent: 'bg-ok/15 text-green-300', pending: 'bg-brand/15 text-blue-300', failed: 'bg-bad/15 text-red-300', skipped: 'bg-white/5 text-muted' }[n.status]}`}>
                    {{ sent: 'enviado', pending: 'na fila', failed: 'falhou', skipped: 'sem canal' }[n.status]}
                  </span>
                </li>
              ))}
            </ul>
          )}
        </Card>
      </div>
    </>
  )
}
